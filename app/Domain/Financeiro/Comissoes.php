<?php

namespace App\Domain\Financeiro;

use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Financeiro\Models\Comissao;
use App\Domain\Financeiro\Models\SessaoConsumida;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\Models\VendaItem;
use App\Support\Dinheiro;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Quanto falta pagar de comissão até uma data: o devido hoje menos o que já foi fechado, por origem
 * (item vendido ou sessão de pacote) e profissional. Estorno ou cancelamento depois do fechamento
 * aparece sozinho como valor negativo. Tudo em centavos.
 */
class Comissoes
{
    private const VENDA = ['venda.parcelas', 'venda.recebimentos', 'venda.atendimento'];

    /** @return Collection<int, array{profissional_id: int, venda_item_id: ?int, sessao_id: ?int, descricao: string, data: Carbon, valor: int}> */
    public static function pendentes(Carbon $ate, ?int $profissionalId = null): Collection
    {
        $dia = $ate->toDateString();
        $hoje = Fuso::hoje()->toDateString();
        $devidas = [];

        foreach (self::itens($dia, $hoje) as $linha) {
            $devidas[self::chave($linha)] = $linha;
        }

        foreach (self::sessoes($dia, $hoje) as $linha) {
            $devidas[self::chave($linha)] = $linha;
        }

        $fechadas = Comissao::query()->with('fechamento')->whereHas('fechamento', fn ($query) => $query->whereNull('cancelado_em'))->get()
            ->groupBy(fn (Comissao $c) => self::chave(['venda_item_id' => $c->venda_item_id, 'sessao_id' => $c->sessao_id, 'profissional_id' => $c->fechamento->profissional_id]));

        foreach ($fechadas as $chave => $linhas) {
            $primeira = $linhas->first();
            $devidas[$chave] ??= [
                'profissional_id' => $primeira->fechamento->profissional_id, 'venda_item_id' => $primeira->venda_item_id, 'sessao_id' => $primeira->sessao_id,
                'descricao' => $primeira->descricao, 'data' => $primeira->data, 'valor' => 0, 'hoje' => 0,
            ];
            $fechado = $linhas->sum(fn (Comissao $c) => Dinheiro::doBanco($c->valor));
            $falta = $devidas[$chave]['valor'] - $fechado;

            // Uma data final anterior ao que já foi fechado não é estorno: só desconta o que falta hoje também.
            $devidas[$chave]['valor'] = $falta < 0 ? min(0, $devidas[$chave]['hoje'] - $fechado) : $falta;
        }

        return collect($devidas)->values()
            ->filter(fn (array $l) => $l['valor'] !== 0 && ($profissionalId === null || $l['profissional_id'] === $profissionalId))
            ->sortBy(fn (array $l) => $l['data']->toDateString())->values();
    }

    /** Itens sem profissional vendidos desde que há regra: não geram comissão, e a tela avisa. */
    public static function semProfissional(): int
    {
        $desde = Models\RegraComissao::query()->min('created_at');

        return $desde === null ? 0 : VendaItem::query()->whereNull('profissional_id')->where('tipo', '!=', TipoItem::Pacote)
            ->where('created_at', '>=', $desde)->whereHas('venda', fn ($query) => $query->whereNull('cancelada_em'))->count();
    }

    private static function chave(array $linha): string
    {
        return ($linha['venda_item_id'] ? 'i'.$linha['venda_item_id'] : 's'.$linha['sessao_id']).':'.$linha['profissional_id'];
    }

    /** @return iterable<array<string, mixed>> */
    private static function itens(string $ate, string $hoje): iterable
    {
        foreach (VendaItem::query()->whereNotNull('comissao')->with(self::VENDA)->get() as $item) {
            $custo = $item->custo_unitario === null ? 0 : Dinheiro::doBanco($item->custo_unitario) * $item->quantidade;
            $quando = self::realizadaEm($item->venda);
            // Nasceu de um atendimento que foi excluído: o serviço não aconteceu.
            if ($item->venda->atendimento === null && ($item->comissao['de_atendimento'] ?? false)) {
                $quando = null;
            }

            $valorNo = fn (string $dia) => self::devido($item->comissao, $item->venda, self::liquido($item, $item->venda), $custo, $item->quantidade, $dia, $quando);

            yield [
                'profissional_id' => (int) $item->profissional_id, 'venda_item_id' => $item->id, 'sessao_id' => null,
                'descricao' => mb_substr("Venda nº {$item->venda->numero} · {$item->descricao}", 0, 250),
                'data' => $quando ?? $item->venda->data, 'valor' => $valorNo($ate), 'hoje' => $valorNo($hoje),
            ];
        }
    }

    /** @return iterable<array<string, mixed>> */
    private static function sessoes(string $ate, string $hoje): iterable
    {
        $sessoes = SessaoConsumida::query()->whereNotNull('comissao')
            ->with(['pacote.venda.parcelas', 'pacote.venda.recebimentos', 'pacote.venda.itens', 'pacote.venda.pacotes'])->get();

        foreach ($sessoes as $sessao) {
            $saldo = $sessao->pacote;
            $venda = $saldo->venda;
            $item = $venda->itens->firstWhere('id', $saldo->venda_item_id);
            $irmaos = $venda->pacotes->where('venda_item_id', $item->id);

            // Reparte o pacote pelo preço avulso de cada procedimento; sem preço, pelo número de sessões.
            $peso = $irmaos->every(fn ($p) => Dinheiro::doBanco($p->preco_avulso ?? 0) > 0)
                ? fn ($p) => Dinheiro::doBanco($p->preco_avulso) * $p->sessoes
                : fn ($p) => $p->sessoes;
            $valorSessao = (int) bcdiv(bcmul((string) self::liquido($item, $venda), (string) $peso($saldo)), (string) max(1, $irmaos->sum($peso) * $saldo->sessoes));

            // A sessão precisa ter sido feita até a data, mesmo com o pacote já pago.
            $valorNo = fn (string $dia) => $sessao->estornada_em || $sessao->usada_em->toDateString() > $dia ? 0 : self::devido(
                $sessao->comissao, $venda, $valorSessao, Dinheiro::doBanco($sessao->comissao['custo'] ?? 0), 1, $dia, $sessao->usada_em,
            );

            yield [
                'profissional_id' => (int) $sessao->comissao['profissional_id'], 'venda_item_id' => null, 'sessao_id' => $sessao->id,
                'descricao' => mb_substr("Sessão · {$saldo->procedimento_nome} · {$saldo->nome} (venda nº {$venda->numero})", 0, 250),
                'data' => $sessao->usada_em, 'valor' => $valorNo($ate), 'hoje' => $valorNo($hoje),
            ];
        }
    }

    /** O item já com a parte dele no desconto da venda. */
    private static function liquido(VendaItem $item, Venda $venda): int
    {
        $subtotal = Dinheiro::doBanco($venda->subtotal);

        return self::parte(Dinheiro::doBanco($item->total), Dinheiro::doBanco($venda->total), $subtotal);
    }

    /** `valor * numerador / denominador`, meio centavo para cima. */
    private static function parte(int $valor, int $numerador, int $denominador): int
    {
        // bcmath: `valor * numerador` estoura o inteiro em vendas muito altas.
        return $denominador <= 0 ? 0 : (int) bcdiv(bcadd(bcmul((string) $valor, (string) $numerador), (string) intdiv($denominador, 2)), (string) $denominador);
    }

    /** O dia em que o serviço contou como feito: o do atendimento realizado, ou o da venda sem atendimento. */
    private static function realizadaEm(Venda $venda): ?Carbon
    {
        $a = $venda->atendimento;

        if (! $a) {
            return $venda->data;
        }

        return $a->status === StatusAtendimento::Realizado ? $a->data_hora->copy()->startOfDay() : null;
    }

    private static function devido(array $regra, Venda $venda, int $valor, int $custo, int $quantidade, string $ate, ?Carbon $feito): int
    {
        if ($venda->cancelada_em) {
            return 0;
        }

        $total = Dinheiro::doBanco($venda->total);
        $recebimentos = $venda->recebimentos->filter(fn ($r) => $r->estornado_em === null && $r->recebido_em->toDateString() <= $ate);

        if ($regra['no_recebimento']) {
            // Cortesia não tem o que receber: conta no dia da venda.
            $liberado = $total === 0 ? ($venda->data->toDateString() <= $ate ? 1 : 0) : $recebimentos->sum(fn ($r) => Dinheiro::doBanco($r->valor));
        } elseif ($feito && $feito->toDateString() <= $ate) {
            $liberado = $total === 0 ? 1 : $total - $venda->parcelas->sum(fn ($p) => Dinheiro::doBanco($p->valor_dispensado));
        } else {
            return 0;
        }

        $todo = max(1, $total);

        if ($regra['forma'] === 'valor') {
            return self::parte(Dinheiro::doBanco($regra['valor']) * $quantidade, $liberado, $todo);
        }

        $base = self::parte($valor - ($regra['desconta_custo'] ? $custo : 0), $liberado, $todo);

        if ($regra['desconta_taxa']) {
            $taxas = $recebimentos->sum(fn ($r) => Dinheiro::doBanco($r->taxa));
            $base -= self::parte($taxas, $valor, $todo);
        }

        return Dinheiro::percentual(max(0, $base), $regra['valor']);
    }
}
