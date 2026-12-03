<?php

namespace App\Filament\Clinica\Resources\Fichas\Pages;

use App\Filament\Clinica\Resources\Fichas\FichaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFichas extends ListRecords
{
    protected static string $resource = FichaResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova ficha')];
    }
}
