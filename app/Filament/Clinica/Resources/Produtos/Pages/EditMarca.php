<?php

namespace App\Filament\Clinica\Resources\Produtos\Pages;

use App\Filament\Clinica\Resources\Produtos\MarcaResource;
use Filament\Resources\Pages\EditRecord;

class EditMarca extends EditRecord
{
    protected static string $resource = MarcaResource::class;

    protected function getRedirectUrl(): string
    {
        return MarcaResource::getUrl('index');
    }
}
