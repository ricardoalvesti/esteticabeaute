<?php

namespace App\Domain\Cofre;

use RuntimeException;

/** O segredo não abre aqui (processo sem a chave) ou não pertence a quem pediu. Nunca leva o segredo na mensagem. */
class SegredoIndisponivel extends RuntimeException {}
