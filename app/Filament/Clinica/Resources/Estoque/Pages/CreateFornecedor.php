<?php

namespace App\Filament\Clinica\Resources\Estoque\Pages;

use App\Filament\Clinica\Resources\Estoque\FornecedorResource;
use Filament\Resources\Pages\CreateRecord;

class CreateFornecedor extends CreateRecord
{
    protected static string $resource = FornecedorResource::class;

    protected static ?string $title = 'Novo fornecedor';

    protected function getRedirectUrl(): string
    {
        return FornecedorResource::getUrl('index');
    }
}
