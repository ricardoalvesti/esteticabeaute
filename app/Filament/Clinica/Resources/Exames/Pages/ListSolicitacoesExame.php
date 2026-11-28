<?php

namespace App\Filament\Clinica\Resources\Exames\Pages;

use App\Filament\Clinica\Resources\Exames\SolicitacaoExameResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSolicitacoesExame extends ListRecords
{
    protected static string $resource = SolicitacaoExameResource::class;

    protected static ?string $title = 'Solicitações de exames';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova solicitação')->icon('heroicon-o-plus')];
    }
}
