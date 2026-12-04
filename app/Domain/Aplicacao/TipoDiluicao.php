<?php

namespace App\Domain\Aplicacao;

/** Os dois preparos do frasco: seca usa 1 mL de soro a cada 100 U; molhada, 2 mL. */
enum TipoDiluicao: string
{
    case Seca = 'seca';
    case Molhada = 'molhada';

    private const TOLERANCIA_ML = 0.005;

    public function fator(): float
    {
        return match ($this) {
            self::Seca => 1.0,
            self::Molhada => 2.0,
        };
    }

    public function rotulo(): string
    {
        return match ($this) {
            self::Seca => 'Seca (1:1)',
            self::Molhada => 'Molhada (1:2)',
        };
    }

    public function diluenteMl(float $frascoUnidades): float
    {
        return $frascoUnidades / 100 * $this->fator();
    }

    /** Tipo que corresponde ao diluente informado, ou null se estiver fora do padrão. */
    public static function identificar(float $frascoUnidades, float $diluenteMl): ?self
    {
        if ($frascoUnidades <= 0 || $diluenteMl <= 0) {
            return null;
        }

        foreach (self::cases() as $tipo) {
            if (abs($tipo->diluenteMl($frascoUnidades) - $diluenteMl) <= self::TOLERANCIA_ML + 1e-9) {
                return $tipo;
            }
        }

        return null;
    }
}
