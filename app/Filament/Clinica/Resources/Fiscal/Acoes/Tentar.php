<?php

namespace App\Filament\Clinica\Resources\Fiscal\Acoes;

use App\Domain\Financeiro\Exceptions\VendaInvalida;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/** Faz e avisa; erro de uso vira mensagem na tela. */
class Tentar
{
    public static function fazer(Action $action, Closure $fazer, string $feito): void
    {
        try {
            $fazer();
        } catch (VendaInvalida $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            $action->halt();
        }

        Notification::make()->title($feito)->success()->send();
    }
}
