<?php

namespace App\Filament\Clinica\Resources\Produtos\Pages;

use App\Filament\Clinica\Resources\Produtos\MarcaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMarcas extends ListRecords
{
    protected static string $resource = MarcaResource::class;

    protected static ?string $title = 'Marcas';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova marca')];
    }
}
