<?php

namespace App\Domain\Financeiro;

use App\Domain\Financeiro\Models\Despesa;
use App\Domain\Financeiro\Models\Parcela;
use App\Domain\Financeiro\Models\Recebimento;
use App\Support\Dinheiro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Regime de caixa: o que o paciente pagou e o que a clínica pagou dentro do período (datas incluídas). Em centavos. */
class Resultado
{
    /** @return array{recebido: int, taxas: int, pago: int, sobrou: int, porForma: array<string, int>, porCategoria: array<string, int>, aReceber: int, aPagar: int} */
    public static function de(Carbon $de, Carbon $ate): array
    {
        $periodo = [$de->toDateString(), $ate->toDateString()];
        $entradas = self::entradas($de, $ate)->with('forma')->get();
        $saidas = self::saidas($de, $ate)->with('categoria')->get();

        $recebido = self::somar($entradas, 'valor');
        $taxas = self::somar($entradas, 'taxa');
        $pago = self::somar($saidas, 'valor_pago');

        return [
            'recebido' => $recebido,
            'taxas' => $taxas,
            'pago' => $pago,
            'sobrou' => $recebido - $taxas - $pago,
            'porForma' => self::agrupar($entradas, fn (Recebimento $r) => $r->forma->nome, 'valor'),
            'porCategoria' => self::agrupar($saidas, fn (Despesa $d) => $d->categoria->nome, 'valor_pago'),
            'aReceber' => Dinheiro::doBanco((string) Parcela::query()->emAberto()->whereBetween('vencimento', $periodo)->sum(DB::raw(Parcela::SALDO_SQL))),
            'aPagar' => Dinheiro::doBanco((string) Despesa::query()->emAberto()->whereBetween('vencimento', $periodo)->sum('valor')),
        ];
    }

    public static function entradas(Carbon $de, Carbon $ate): Builder
    {
        return Recebimento::query()->whereNull('estornado_em')->whereBetween('recebido_em', [$de->toDateString(), $ate->toDateString()]);
    }

    public static function saidas(Carbon $de, Carbon $ate): Builder
    {
        return Despesa::query()->pagas()->whereBetween('pago_em', [$de->toDateString(), $ate->toDateString()]);
    }

    private static function somar(Collection $linhas, string $coluna): int
    {
        return $linhas->sum(fn ($l) => Dinheiro::doBanco($l->{$coluna}));
    }

    /** @return array<string, int> do maior para o menor */
    private static function agrupar(Collection $linhas, callable $nome, string $coluna): array
    {
        return $linhas->groupBy($nome)->map(fn (Collection $g) => self::somar($g, $coluna))->sortDesc()->all();
    }
}
