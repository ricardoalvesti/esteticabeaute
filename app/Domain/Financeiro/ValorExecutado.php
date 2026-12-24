<?php

namespace App\Domain\Financeiro;

use App\Domain\Financeiro\Models\PacientePacote;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\Models\VendaItem;
use App\Support\Dinheiro;

/** Quanto vale o que foi feito, em centavos. Comissões e relatórios usam a mesma conta. */
class ValorExecutado
{
    /** O item já com a parte dele no desconto da venda. */
    public static function item(VendaItem $item, Venda $venda): int
    {
        return self::parte(Dinheiro::doBanco($item->total), Dinheiro::doBanco($venda->total), Dinheiro::doBanco($venda->subtotal));
    }

    /** Uma sessão do pacote: reparte pelo preço avulso de cada procedimento; sem preço, pelo número de sessões. */
    public static function sessao(PacientePacote $saldo): int
    {
        $venda = $saldo->venda;
        $item = $venda->itens->firstWhere('id', $saldo->venda_item_id);
        $irmaos = $venda->pacotes->where('venda_item_id', $item->id);

        $peso = $irmaos->every(fn ($p) => Dinheiro::doBanco($p->preco_avulso ?? 0) > 0)
            ? fn ($p) => Dinheiro::doBanco($p->preco_avulso) * $p->sessoes
            : fn ($p) => $p->sessoes;

        return (int) bcdiv(bcmul((string) self::item($item, $venda), (string) $peso($saldo)), (string) max(1, $irmaos->sum($peso) * $saldo->sessoes));
    }

    /** `valor * numerador / denominador`, meio centavo para cima. */
    public static function parte(int $valor, int $numerador, int $denominador): int
    {
        // bcmath: `valor * numerador` estoura o inteiro em vendas muito altas.
        return $denominador <= 0 ? 0 : (int) bcdiv(bcadd(bcmul((string) $valor, (string) $numerador), (string) intdiv($denominador, 2)), (string) $denominador);
    }
}
