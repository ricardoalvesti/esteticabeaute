<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Filament\Clinica\Resources\Financeiro\CategoriaDespesaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCategoriasDespesa extends ListRecords
{
    protected static string $resource = CategoriaDespesaResource::class;

    protected static ?string $title = 'Categorias de despesa';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova categoria')];
    }
}
