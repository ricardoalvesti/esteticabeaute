<?php

namespace App\Domain\Financeiro\Exceptions;

use RuntimeException;

/** Regra do financeiro não atendida. A mensagem já é a que a pessoa lê na tela. */
class VendaInvalida extends RuntimeException {}
