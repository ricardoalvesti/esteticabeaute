<?php

namespace App\Filament\Clinica\Resources\Estoque\Pages;

use App\Filament\Clinica\Resources\Estoque\FornecedorResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFornecedores extends ListRecords
{
    protected static string $resource = FornecedorResource::class;

    protected static ?string $title = 'Fornecedores';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Novo fornecedor')];
    }
}
