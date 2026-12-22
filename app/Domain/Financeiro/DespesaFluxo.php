<?php

namespace App\Domain\Financeiro;

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Estoque\Models\Compra;
use App\Domain\Estoque\Models\Fornecedor;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\CategoriaDespesa;
use App\Domain\Financeiro\Models\Despesa;
use App\Domain\Financeiro\Models\FechamentoComissao;
use App\Domain\Financeiro\Models\FormaPagamento;
use App\Models\User;
use App\Support\Dinheiro;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Única porta de gravação das despesas. Um pagamento por despesa; nada se apaga. */
class DespesaFluxo
{
    public const MAX_VEZES = 60;

    private const MAX_VALOR = 9_999_999_999;

    /**
     * `valor` é o de cada parcela, repetida `vezes` meses; com `valores` (compra a prazo) vale a lista.
     * `pago` quita a primeira.
     *
     * @param  array{chave: string, categoria_id: int, descricao: string, valor?: int, valores?: list<int>, vencimento: Carbon, vezes?: int,
     *     pago?: ?array{em: Carbon, valor?: ?int, forma_id: ?int}, fornecedor_id?: ?int, compra_id?: ?int, fechamento_id?: ?int, observacoes?: ?string}  $dados
     * @return Collection<int, Despesa>
     */
    public static function lancar(array $dados, User $autor): Collection
    {
        return DB::transaction(function () use ($dados, $autor) {
            // Uma por vez na clínica: o segundo toque em Salvar espera o primeiro e encontra a chave.
            Conta::query()->whereKey(app(ContaAtual::class)->exigir())->lock('for no key update')->first();

            if (($existentes = Despesa::where('chave', $dados['chave'])->orderBy('parcela')->get())->isNotEmpty()) {
                return $existentes;
            }

            $vezes = isset($dados['valores']) ? count($dados['valores']) : (int) ($dados['vezes'] ?? 1);
            $descricao = trim($dados['descricao']);

            if ($vezes < 1 || $vezes > self::MAX_VEZES) {
                throw new VendaInvalida('Repita por no máximo '.self::MAX_VEZES.' meses.');
            }

            if ($descricao === '') {
                throw new VendaInvalida('Informe a descrição.');
            }

            $valores = $dados['valores'] ?? array_fill(0, $vezes, (int) $dados['valor']);
            array_map(self::conferirValor(...), $valores);
            $categoria = CategoriaDespesa::findOrFail($dados['categoria_id']);
            $fornecedor = empty($dados['fornecedor_id']) ? null : Fornecedor::findOrFail($dados['fornecedor_id'])->id;
            $vencimentos = Parcelamento::vencimentos($dados['vencimento'], $vezes);
            $serie = $vezes > 1 ? (string) Str::uuid() : null;

            $todas = collect($vencimentos)->map(fn (Carbon $vencimento, int $i) => Despesa::create([
                'chave' => $dados['chave'],
                'categoria_id' => $categoria->id,
                'fornecedor_id' => $fornecedor,
                'compra_id' => $dados['compra_id'] ?? null,
                'fechamento_id' => $dados['fechamento_id'] ?? null,
                'descricao' => mb_substr($descricao, 0, 200),
                'valor' => Dinheiro::paraBanco($valores[$i]),
                'vencimento' => $vencimento,
                'serie' => $serie,
                'parcela' => $i + 1,
                'parcelas' => $vezes,
                'observacoes' => $dados['observacoes'] ?? null,
                'criada_por' => $autor->id,
            ]));

            if ($pago = $dados['pago'] ?? null) {
                self::pagar($todas->first(), $pago['valor'] ?? $valores[0], $pago['forma_id'], $pago['em'], $autor);
            }

            return $todas;
        });
    }

    public static function pagar(Despesa $despesa, int $centavos, ?int $formaId, Carbon $data, User $autor): void
    {
        DB::transaction(function () use ($despesa, $centavos, $formaId, $data, $autor) {
            $atual = self::travar($despesa);

            match (true) {
                $atual->cancelada_em !== null => throw new VendaInvalida('Esta despesa foi cancelada.'),
                $atual->pago_em !== null => throw new VendaInvalida('Esta despesa já foi paga.'),
                $data->copy()->startOfDay()->gt(Fuso::hoje()) => throw new VendaInvalida('A data do pagamento não pode ser no futuro.'),
                default => self::conferirValor($centavos),
            };

            $atual->update([
                'pago_em' => $data,
                'valor_pago' => Dinheiro::paraBanco($centavos),
                'forma_pagamento_id' => $formaId ? FormaPagamento::findOrFail($formaId)->id : null,
                'paga_por' => $autor->id,
            ]);
        });
    }

    public static function estornarPagamento(Despesa $despesa, User $autor, string $motivo): void
    {
        DB::transaction(function () use ($despesa, $autor, $motivo) {
            $atual = self::travar($despesa);

            if ($atual->pago_em === null || $atual->cancelada_em !== null) {
                throw new VendaInvalida('Esta despesa não está paga.');
            }

            // O pagamento desfeito fica no histórico.
            activity('financeiro')->performedOn($atual)->causedBy($autor)->withProperties([
                'conta_id' => $atual->conta_id, 'motivo' => $motivo, 'pago_em' => $atual->pago_em->toDateString(), 'valor_pago' => $atual->valor_pago,
            ])->log('Pagamento estornado');

            $atual->update(['pago_em' => null, 'valor_pago' => null, 'forma_pagamento_id' => null, 'paga_por' => null]);
        });
    }

    /** Com `proximas`, cancela também as parcelas seguintes da série que ainda não foram pagas. */
    public static function cancelar(Despesa $despesa, User $autor, string $motivo, bool $proximas = false): void
    {
        DB::transaction(function () use ($despesa, $autor, $motivo, $proximas) {
            $atual = self::travar($despesa);

            match (true) {
                $atual->cancelada_em !== null => throw new VendaInvalida('Esta despesa já foi cancelada.'),
                $atual->pago_em !== null => throw new VendaInvalida('Estorne o pagamento antes de cancelar.'),
                $atual->compra_id !== null => throw new VendaInvalida('Esta conta é de uma compra: cancele a compra.'),
                $atual->fechamento_id !== null => throw new VendaInvalida('Esta conta é de um fechamento de comissão: cancele o fechamento.'),
                default => null,
            };

            $atual->update(self::cancelamento($autor, $motivo));

            if ($proximas && $atual->serie) {
                Despesa::query()->emAberto()->where('serie', $atual->serie)->where('parcela', '>', $atual->parcela)->update(self::cancelamento($autor, $motivo));
            }
        });
    }

    /** A compra foi cancelada: as contas dela saem, pagas ou não. */
    public static function cancelarDaCompra(Compra $compra, User $autor): void
    {
        Despesa::query()->where('compra_id', $compra->id)->whereNull('cancelada_em')->update(self::cancelamento($autor, 'Compra cancelada'));
    }

    public static function cancelarDoFechamento(FechamentoComissao $fechamento, User $autor): void
    {
        Despesa::query()->where('fechamento_id', $fechamento->id)->whereNull('cancelada_em')->update(self::cancelamento($autor, 'Fechamento cancelado'));
    }

    private static function travar(Despesa $despesa): Despesa
    {
        return Despesa::query()->lockForUpdate()->findOrFail($despesa->id);
    }

    private static function cancelamento(User $autor, string $motivo): array
    {
        return ['cancelada_em' => now(), 'cancelada_por' => $autor->id, 'motivo_cancelamento' => $motivo];
    }

    private static function conferirValor(int $centavos): void
    {
        if ($centavos <= 0 || $centavos > self::MAX_VALOR) {
            throw new VendaInvalida('Informe um valor maior que zero.');
        }
    }
}
