<?php

namespace App\Domain\Contas\Exceptions;

use RuntimeException;

class ContaDiferenteDaAtual extends RuntimeException
{
    public function __construct(int $informada, int $atual)
    {
        parent::__construct("Gravação recusada: registro da clínica {$informada} com a clínica {$atual} ativa.");
    }
}
