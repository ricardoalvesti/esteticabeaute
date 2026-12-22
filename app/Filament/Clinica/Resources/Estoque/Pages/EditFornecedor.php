<?php

namespace App\Filament\Clinica\Resources\Estoque\Pages;

use App\Filament\Clinica\Resources\Estoque\FornecedorResource;
use Filament\Resources\Pages\EditRecord;

class EditFornecedor extends EditRecord
{
    protected static string $resource = FornecedorResource::class;

    protected function getRedirectUrl(): string
    {
        return FornecedorResource::getUrl('index');
    }
}
