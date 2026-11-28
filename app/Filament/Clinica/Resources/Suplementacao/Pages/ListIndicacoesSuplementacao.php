<?php

namespace App\Filament\Clinica\Resources\Suplementacao\Pages;

use App\Filament\Clinica\Resources\Suplementacao\IndicacaoSuplementacaoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListIndicacoesSuplementacao extends ListRecords
{
    protected static string $resource = IndicacaoSuplementacaoResource::class;

    protected static ?string $title = 'Suplementação';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova indicação')->icon('heroicon-o-plus')];
    }
}
