<?php

namespace App\Domain\Fiscal\Jobs;

use App\Domain\Fiscal\NotaFluxo;

class CancelarNota extends TrabalhoDeNota
{
    protected function fazer(): void
    {
        NotaFluxo::processarCancelamento($this->notaId);
    }
}
