<?php

namespace App\Domain\Fichas\Exceptions;

use RuntimeException;

/** Algo falta ou não confere. A mensagem é mostrada ao usuário. */
class FichaInvalida extends RuntimeException
{
}
