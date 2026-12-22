<?php

namespace App\Domain\Fiscal\Jobs;

use App\Domain\Fiscal\NotaFluxo;

class ConsultarNota extends TrabalhoDeNota
{
    protected function fazer(): void
    {
        NotaFluxo::conferir($this->notaId);
    }
}
