<?php

namespace App\Filament\Clinica\Resources\Exames\Pages;

use App\Filament\Clinica\Resources\Exames\ResultadoExameResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListResultadosExame extends ListRecords
{
    protected static string $resource = ResultadoExameResource::class;

    protected static ?string $title = 'Resultados de exames';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Anexar resultado')->icon('heroicon-o-paper-clip')];
    }
}
