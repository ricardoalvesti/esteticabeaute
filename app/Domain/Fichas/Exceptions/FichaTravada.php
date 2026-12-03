<?php

namespace App\Domain\Fichas\Exceptions;

use RuntimeException;

/** Tentativa de mudar uma ficha que já foi assinada, finalizada ou revogada. */
class FichaTravada extends RuntimeException
{
    public function __construct(string $mensagem = 'Esta ficha não pode mais ser alterada. Para corrigir, crie uma nova versão.')
    {
        parent::__construct($mensagem);
    }
}
