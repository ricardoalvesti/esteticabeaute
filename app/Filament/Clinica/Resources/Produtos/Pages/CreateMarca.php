<?php

namespace App\Filament\Clinica\Resources\Produtos\Pages;

use App\Filament\Clinica\Resources\Produtos\MarcaResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMarca extends CreateRecord
{
    protected static string $resource = MarcaResource::class;

    protected static ?string $title = 'Nova marca';

    protected function getRedirectUrl(): string
    {
        return MarcaResource::getUrl('index');
    }
}
