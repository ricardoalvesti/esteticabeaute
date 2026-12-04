<?php

namespace App\Filament\Clinica\Resources\Produtos\Pages;

use App\Filament\Clinica\Resources\Produtos\ProdutoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProdutos extends ListRecords
{
    protected static string $resource = ProdutoResource::class;

    protected static ?string $title = 'Produtos';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Novo produto')];
    }
}
