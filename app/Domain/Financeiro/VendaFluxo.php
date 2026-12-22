<?php

namespace App\Domain\Financeiro;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Estoque\EstoqueFluxo;
use App\Domain\Estoque\Models\CompraItem;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\FormaPagamento;
use App\Domain\Financeiro\Models\PacientePacote;
use App\Domain\Financeiro\Models\Parcela;
use App\Domain\Financeiro\Models\Recebimento;
use App\Domain\Financeiro\Models\SessaoConsumida;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Fiscal\NotaFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Models\User;
use App\Support\Dinheiro;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Única porta de gravação de vendas, parcelas e recebimentos (o saldo dos pacotes é de PacoteFluxo). Valores sempre em centavos. */
class VendaFluxo
{
    public const MAX_PARCELAS = 24;

    /** R$ 99.999.999,99: acima disso é erro de digitação. */
    private const MAX_TOTAL = 9_999_999_999;

    /**
     * @param  array{chave: string, paciente_id: int, atendimento_id?: ?int, data?: ?Carbon, desconto?: int, observacoes?: ?string,
     *     itens: list<array{tipo: string, id: int, quantidade: int, preco: int, profissional_id?: ?int}>, condicao: string,
     *     forma_pagamento_id?: ?int, sinal?: int, vezes?: int, primeiro_vencimento?: ?Carbon}  $dados
     */
    public static function registrar(array $dados, User $autor): Venda
    {
        return DB::transaction(function () use ($dados, $autor) {
            // A trava na clínica numera sem buracos e faz o segundo toque em Salvar esperar o primeiro.
            // Não usa "for update": ele bloquearia qualquer gravação da clínica, que confere a conta pela chave estrangeira.
            Conta::query()->lock('for no key update')->findOrFail(app(ContaAtual::class)->exigir());

            if ($existente = Venda::where('chave', $dados['chave'])->first()) {
                return $existente;
            }

            $itens = self::montarItens($dados['itens']);
            $subtotal = array_sum(array_column($itens, 'centavos'));
            $desconto = $dados['desconto'] ?? 0;

            match (true) {
                $subtotal > self::MAX_TOTAL => throw new VendaInvalida('O total está alto demais. Confira a quantidade e o preço.'),
                $desconto < 0 => throw new VendaInvalida('O desconto não pode ser negativo.'),
                $desconto > $subtotal => throw new VendaInvalida('O desconto não pode ser maior que o total.'),
                default => null,
            };

            $total = $subtotal - $desconto;
            $data = ($dados['data'] ?? null) ?: Fuso::hoje();
            [$plano, $forma] = self::planejar($dados, $total, $data);
            // Quem foi excluído depois de atendido ainda pode pagar pelo atendimento.
            $paciente = Paciente::query()->when($dados['atendimento_id'] ?? null, fn ($query) => $query->withTrashed())->findOrFail($dados['paciente_id']);

            $venda = Venda::create([
                'numero' => (int) Venda::max('numero') + 1,
                'chave' => $dados['chave'],
                'paciente_id' => $paciente->id,
                'atendimento_id' => self::atendimentoLivre($dados['atendimento_id'] ?? null, $paciente, $dados['itens']),
                'data' => $data,
                'subtotal' => Dinheiro::paraBanco($subtotal),
                'desconto' => Dinheiro::paraBanco($desconto),
                'total' => Dinheiro::paraBanco($total),
                'observacoes' => $dados['observacoes'] ?? null,
                'criada_por' => $autor->id,
            ]);

            foreach ($itens as ['campos' => $campos]) {
                $venda->itens()->create($campos);
            }

            // Marca na fotografia: se o atendimento for excluído, a comissão não vira "venda avulsa".
            if ($venda->atendimento_id) {
                $venda->itens()->whereNotNull('comissao')->get()->each(fn ($i) => $i->update(['comissao' => $i->comissao + ['de_atendimento' => true]]));
            }

            PacoteFluxo::criarSaldos($venda);

            foreach ($plano as $i => [$valor, $vencimento]) {
                $parcela = $venda->parcelas()->create(['numero' => $i + 1, 'vencimento' => $vencimento, 'valor' => Dinheiro::paraBanco($valor)]);

                if ($i === 0 && $forma) {
                    self::receber($parcela, $valor, $forma, $data, $autor, (string) Str::uuid());
                }
            }

            // Comprou o pacote no fim do atendimento: a sessão de hoje já sai dele.
            if ($venda->atendimento_id) {
                PacoteFluxo::conferir($venda->atendimento);
            }

            EstoqueFluxo::conferirVenda($venda, $autor);

            return $venda->load(['itens', 'parcelas.venda', 'recebimentos']);
        });
    }

    public static function receber(Parcela $parcela, int $centavos, FormaPagamento $forma, Carbon $data, User $autor, string $chave): Recebimento
    {
        return DB::transaction(function () use ($parcela, $centavos, $forma, $data, $autor, $chave) {
            $atual = Parcela::query()->lockForUpdate()->findOrFail($parcela->id);

            if ($existente = Recebimento::where('chave', $chave)->first()) {
                return $existente;
            }

            match (true) {
                $atual->venda->cancelada_em !== null => throw new VendaInvalida('Esta venda foi cancelada.'),
                $centavos <= 0 => throw new VendaInvalida('Informe um valor maior que zero.'),
                $centavos > $atual->saldo() => throw new VendaInvalida('O valor é maior que o saldo da parcela.'),
                $data->copy()->startOfDay()->gt(Fuso::hoje()) => throw new VendaInvalida('A data do recebimento não pode ser no futuro.'),
                default => null,
            };

            $taxa = Dinheiro::percentual($centavos, $forma->taxa_percentual);

            $recebimento = $atual->recebimentos()->create([
                'forma_pagamento_id' => $forma->id,
                'chave' => $chave,
                'valor' => Dinheiro::paraBanco($centavos),
                'taxa' => Dinheiro::paraBanco($taxa),
                'liquido' => Dinheiro::paraBanco($centavos - $taxa),
                'recebido_em' => $data,
                'previsto_em' => $data->copy()->addDays((int) $forma->dias_para_receber),
                'recebido_por' => $autor->id,
            ]);

            self::recalcular($atual);

            return $recebimento;
        });
    }

    public static function estornar(Recebimento $recebimento, User $autor, string $motivo): void
    {
        DB::transaction(function () use ($recebimento, $autor, $motivo) {
            $parcela = Parcela::query()->lockForUpdate()->findOrFail($recebimento->parcela_id);
            $atual = Recebimento::findOrFail($recebimento->id);

            if ($atual->estornado_em) {
                throw new VendaInvalida('Este recebimento já foi estornado.');
            }

            $atual->update(['estornado_em' => now(), 'estornado_por' => $autor->id, 'motivo_estorno' => $motivo]);
            self::recalcular($parcela);
        });
    }

    /** Perdoa o que falta de uma parcela. Não conta como recebido. */
    public static function dispensar(Parcela $parcela, User $autor, string $motivo): void
    {
        DB::transaction(function () use ($parcela, $autor, $motivo) {
            $atual = Parcela::query()->lockForUpdate()->findOrFail($parcela->id);

            match (true) {
                $atual->venda->cancelada_em !== null => throw new VendaInvalida('Esta venda foi cancelada.'),
                $atual->saldo() <= 0 => throw new VendaInvalida('Esta parcela não tem saldo.'),
                default => null,
            };

            $atual->update([
                'valor_dispensado' => Dinheiro::paraBanco(Dinheiro::doBanco($atual->valor_dispensado) + $atual->saldo()),
                'dispensada_em' => now(),
                'dispensada_por' => $autor->id,
                'motivo_dispensa' => $motivo,
            ]);
        });
    }

    public static function cancelar(Venda $venda, User $autor, string $motivo): void
    {
        DB::transaction(function () use ($venda, $autor, $motivo) {
            // O atendimento vem antes dos saldos, na mesma ordem de PacoteFluxo.
            $atendimento = $venda->atendimento_id ? Atendimento::query()->lockForUpdate()->find($venda->atendimento_id) : null;
            // As mesmas linhas que `receber` trava: ninguém recebe enquanto a venda é cancelada.
            Parcela::query()->where('venda_id', $venda->id)->orderBy('id')->lockForUpdate()->get();
            $atual = Venda::query()->lockForUpdate()->findOrFail($venda->id);

            if ($atual->cancelada_em) {
                throw new VendaInvalida('Esta venda foi cancelada.');
            }

            if ($atual->recebimentos()->whereNull('estornado_em')->exists()) {
                throw new VendaInvalida('Estorne os recebimentos antes de cancelar a venda.');
            }

            $saldos = PacientePacote::query()->where('venda_id', $atual->id)->orderBy('id')->lockForUpdate()->pluck('id');

            if (SessaoConsumida::whereIn('paciente_pacote_id', $saldos)->whereNull('estornada_em')->exists()) {
                throw new VendaInvalida('Este pacote já teve sessões usadas. Desfaça as baixas antes de cancelar.');
            }

            NotaFluxo::aoCancelarVenda($atual, $autor);

            $atual->update(['cancelada_em' => now(), 'cancelada_por' => $autor->id, 'motivo_cancelamento' => $motivo]);

            // Cobrança avulsa por engano: se o paciente tem pacote, o atendimento passa a usá-lo.
            if ($atendimento) {
                PacoteFluxo::conferir($atendimento);
            }

            EstoqueFluxo::devolverVenda($atual, $autor); // produtos: a última trava
        });
    }

    /** @return list<array{centavos: int, campos: array<string, mixed>}> */
    private static function montarItens(array $itens): array
    {
        if ($itens === []) {
            throw new VendaInvalida('Adicione pelo menos um item.');
        }

        return array_map(function (array $item) {
            $tipo = TipoItem::from($item['tipo']);
            $cadastro = $tipo->modelo()::query()->findOrFail($item['id']);

            if ($item['quantidade'] < 1 || $item['preco'] < 0) {
                throw new VendaInvalida('Confira a quantidade e o preço dos itens.');
            }

            $total = $item['preco'] * $item['quantidade'];

            return ['centavos' => $total, 'campos' => [
                'tipo' => $tipo,
                $tipo->value.'_id' => $cadastro->getKey(),
                'profissional_id' => $item['profissional_id'] ?? null,
                'comissao' => RegrasComissao::fotografia($tipo, $cadastro->getKey(), $item['profissional_id'] ?? null),
                'descricao' => $tipo->descricaoDe($cadastro),
                'quantidade' => $item['quantidade'],
                'preco_unitario' => Dinheiro::paraBanco($item['preco']),
                'custo_unitario' => $cadastro->custo,
                'compra_item_id' => $tipo === TipoItem::Produto ? CompraItem::ultimoDe($cadastro->getKey())?->id : null,
                'total' => Dinheiro::paraBanco($total),
            ]];
        }, array_values($itens));
    }

    /**
     * Parcelas e, quando a primeira já entra paga, a forma usada.
     *
     * @return array{list<array{int, Carbon}>, ?FormaPagamento}
     */
    private static function planejar(array $dados, int $total, Carbon $data): array
    {
        if ($total === 0) {
            return [[], null]; // cortesia
        }

        $condicao = CondicaoPagamento::from($dados['condicao']);
        $forma = null;

        if ($condicao !== CondicaoPagamento::Depois) {
            $forma = empty($dados['forma_pagamento_id'])
                ? throw new VendaInvalida('Escolha a forma de pagamento.')
                : FormaPagamento::findOrFail($dados['forma_pagamento_id']);
        }

        if ($condicao === CondicaoPagamento::Agora) {
            return [[[$total, $data]], $forma];
        }

        $sinal = $condicao === CondicaoPagamento::Sinal ? ($dados['sinal'] ?? 0) : null;

        if ($sinal !== null && ($sinal <= 0 || $sinal >= $total)) {
            throw new VendaInvalida('O sinal precisa ser maior que zero e menor que o total.');
        }

        $vezes = $dados['vezes'] ?? 1;

        if ($vezes < 1 || $vezes > self::MAX_PARCELAS) {
            throw new VendaInvalida('Informe de 1 a '.self::MAX_PARCELAS.' parcelas.');
        }

        $primeiro = ($dados['primeiro_vencimento'] ?? null) ?: $data->copy()->addMonthNoOverflow();
        $resto = array_map(null, Parcelamento::dividir($total - (int) $sinal, $vezes), Parcelamento::vencimentos($primeiro, $vezes));

        return [$sinal === null ? $resto : [[$sinal, $data], ...$resto], $forma];
    }

    private static function atendimentoLivre(?int $id, Paciente $paciente, array $itens): ?int
    {
        if (! $id) {
            return null;
        }

        $atendimento = Atendimento::where('paciente_id', $paciente->id)->lockForUpdate()->findOrFail($id);

        if (Venda::ativas()->where('atendimento_id', $id)->exists()) {
            throw new VendaInvalida('Este atendimento já foi cobrado.');
        }

        $avulso = collect($itens)->contains(fn (array $i) => $i['tipo'] === TipoItem::Procedimento->value && (int) $i['id'] === $atendimento->procedimento_id);

        if ($avulso && $atendimento->sessao()->exists()) {
            throw new VendaInvalida('Este atendimento já usou uma sessão do pacote. Desfaça a baixa para cobrar à parte.');
        }

        return $id;
    }

    private static function recalcular(Parcela $parcela): void
    {
        $soma = $parcela->recebimentos()->whereNull('estornado_em')->pluck('valor')->sum(fn ($v) => Dinheiro::doBanco($v));
        $parcela->update(['valor_recebido' => Dinheiro::paraBanco((int) $soma)]);
    }
}
