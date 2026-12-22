<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Filament\Clinica\Resources\Financeiro\CategoriaDespesaResource;
use Filament\Resources\Pages\EditRecord;

class EditCategoriaDespesa extends EditRecord
{
    protected static string $resource = CategoriaDespesaResource::class;

    protected function getRedirectUrl(): string
    {
        return CategoriaDespesaResource::getUrl('index');
    }
}
