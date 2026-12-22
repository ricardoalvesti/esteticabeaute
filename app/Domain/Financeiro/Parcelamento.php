<?php

namespace App\Domain\Financeiro;

use Illuminate\Support\Carbon;
use InvalidArgumentException;

/** Valores e vencimentos das parcelas. A soma é sempre exata: o centavo que sobra vai para as primeiras. */
class Parcelamento
{
    /** @return list<int> */
    public static function dividir(int $centavos, int $vezes): array
    {
        if ($vezes < 1) {
            throw new InvalidArgumentException('Informe pelo menos uma parcela.');
        }

        $base = intdiv($centavos, $vezes);
        $sobra = $centavos % $vezes;

        return array_map(fn (int $i) => $base + ($i < $sobra ? 1 : 0), range(0, $vezes - 1));
    }

    /** @return list<Carbon> sempre contados a partir do primeiro, para 31/01 voltar a 31/03 */
    public static function vencimentos(Carbon $primeiro, int $vezes): array
    {
        return array_map(fn (int $i) => $primeiro->copy()->addMonthsNoOverflow($i), range(0, $vezes - 1));
    }
}
