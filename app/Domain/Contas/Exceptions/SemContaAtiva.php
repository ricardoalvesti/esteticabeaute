<?php

namespace App\Domain\Contas\Exceptions;

use RuntimeException;

class SemContaAtiva extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Nenhuma clínica ativa na requisição: dados de clínica não podem ser gravados sem contexto.');
    }
}
