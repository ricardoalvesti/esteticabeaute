<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Filament\Clinica\Resources\Financeiro\PacoteResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePacote extends CreateRecord
{
    protected static string $resource = PacoteResource::class;

    protected static ?string $title = 'Novo pacote';

    protected function getRedirectUrl(): string
    {
        return PacoteResource::getUrl('index');
    }
}
