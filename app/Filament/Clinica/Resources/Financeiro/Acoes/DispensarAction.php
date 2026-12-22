<?php

namespace App\Filament\Clinica\Resources\Financeiro\Acoes;

use App\Domain\Financeiro\Models\Parcela;
use App\Domain\Financeiro\VendaFluxo;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/** Perdoar o que falta de uma parcela: só o administrador, com motivo. */
class DispensarAction
{
    public static function make(): Action
    {
        return MotivoAction::make('dispensar', 'Parcela dispensada', fn (Parcela $p, string $motivo) => VendaFluxo::dispensar($p, auth()->user(), $motivo))
            ->label('Dispensar')->icon(Heroicon::OutlinedHandRaised)
            ->modalHeading('Dispensar o que falta?')
            ->modalDescription('O paciente deixa de dever esta parcela. Não conta como recebido e não dá para desfazer.')
            ->modalSubmitActionLabel('Dispensar')
            ->hidden(fn (Parcela $record) => $record->venda->cancelada_em !== null || $record->saldo() <= 0);
    }
}
