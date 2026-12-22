<?php

namespace App\Domain\Fiscal;

use App\Domain\Financeiro\Exceptions\VendaInvalida;

/** Erro de uso com mensagem para a tela. Filho de VendaInvalida para as ações do financeiro já tratarem. */
class NotaInvalida extends VendaInvalida {}
