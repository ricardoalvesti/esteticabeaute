<?php

namespace App\Domain\Fiscal\Canais;

use App\Domain\Fiscal\Canais\Nacional\Nacional;
use App\Domain\Fiscal\EmissorFiscal;
use App\Domain\Fiscal\NotaInvalida;

/** Qual emissor atende o canal gravado na nota. */
class Canais
{
    public static function emissor(string $canal): EmissorFiscal
    {
        return match ($canal) {
            'simulado' => app(Simulado::class),
            'nacional' => app(Nacional::class),
            default => throw new NotaInvalida('Este canal de emissão ainda não está disponível.'),
        };
    }
}
