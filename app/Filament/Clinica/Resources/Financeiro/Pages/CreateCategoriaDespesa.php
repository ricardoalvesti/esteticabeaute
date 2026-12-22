<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Filament\Clinica\Resources\Financeiro\CategoriaDespesaResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCategoriaDespesa extends CreateRecord
{
    protected static string $resource = CategoriaDespesaResource::class;

    protected static ?string $title = 'Nova categoria';

    protected function getRedirectUrl(): string
    {
        return CategoriaDespesaResource::getUrl('index');
    }
}
