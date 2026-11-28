<?php

namespace App\Filament\Clinica\Resources\Suplementacao\Pages;

use App\Filament\Clinica\Resources\Suplementacao\SuplementoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSuplementos extends ListRecords
{
    protected static string $resource = SuplementoResource::class;

    protected static ?string $title = 'Suplementos e vitaminas';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Novo suplemento')->icon('heroicon-o-plus')];
    }
}
