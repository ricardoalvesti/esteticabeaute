<?php

namespace App\Domain\Planos\Exceptions;

use DomainException;

/** Última barreira: a tela já avisa antes, mas nenhum caminho consegue passar do limite do plano. */
class LimiteDoPlanoAtingido extends DomainException {}
