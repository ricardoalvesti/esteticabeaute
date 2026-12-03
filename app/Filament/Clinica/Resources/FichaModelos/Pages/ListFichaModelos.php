<?php

namespace App\Filament\Clinica\Resources\FichaModelos\Pages;

use App\Filament\Clinica\Resources\FichaModelos\FichaModeloResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFichaModelos extends ListRecords
{
    protected static string $resource = FichaModeloResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Novo modelo')];
    }
}
