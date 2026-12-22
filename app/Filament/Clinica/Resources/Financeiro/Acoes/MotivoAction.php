<?php

namespace App\Filament\Clinica\Resources\Financeiro\Acoes;

use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\PermissoesFinanceiro;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

/** Cancelar ou estornar: só o administrador, com motivo obrigatório. Nada é apagado. */
class MotivoAction
{
    /** @param Closure(Model, string, array): void $fazer */
    public static function make(string $nome, string $feito, Closure $fazer): Action
    {
        return Action::make($nome)
            ->color('danger')
            ->requiresConfirmation()
            ->authorize(fn () => PermissoesFinanceiro::administra(auth()->user()))
            ->schema([TextInput::make('motivo')->label('Motivo')->required()->maxLength(200)])
            ->action(function (Model $record, array $data, Action $action, $livewire) use ($feito, $fazer): void {
                try {
                    $fazer($record, $data['motivo'], $data);
                } catch (VendaInvalida $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title($feito)->success()->send();
                $livewire->dispatch('es-venda-atualizada');
            });
    }
}
