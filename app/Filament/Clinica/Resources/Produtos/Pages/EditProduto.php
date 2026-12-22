<?php

namespace App\Filament\Clinica\Resources\Produtos\Pages;

use App\Filament\Clinica\Resources\Financeiro\Concerns\EscondeCusto;
use App\Filament\Clinica\Resources\Produtos\ProdutoResource;
use Filament\Resources\Pages\EditRecord;

class EditProduto extends EditRecord
{
    use EscondeCusto;

    protected static string $resource = ProdutoResource::class;

    protected function getRedirectUrl(): string
    {
        return ProdutoResource::getUrl('index');
    }
}
