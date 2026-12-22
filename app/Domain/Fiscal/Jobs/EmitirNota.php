<?php

namespace App\Domain\Fiscal\Jobs;

use App\Domain\Fiscal\NotaFluxo;

class EmitirNota extends TrabalhoDeNota
{
    protected function fazer(): void
    {
        NotaFluxo::processar($this->notaId);
    }
}
