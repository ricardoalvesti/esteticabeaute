<?php

namespace App\Filament\Clinica\Resources\Produtos\Pages;

use App\Filament\Clinica\Resources\Produtos\ProdutoResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProduto extends CreateRecord
{
    protected static string $resource = ProdutoResource::class;

    protected static ?string $title = 'Novo produto';

    protected function getRedirectUrl(): string
    {
        return ProdutoResource::getUrl('index');
    }
}
