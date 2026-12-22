<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Filament\Clinica\Resources\Financeiro\PacoteResource;
use Filament\Resources\Pages\EditRecord;

class EditPacote extends EditRecord
{
    protected static string $resource = PacoteResource::class;

    protected static ?string $title = 'Editar pacote';

    protected function getRedirectUrl(): string
    {
        return PacoteResource::getUrl('index');
    }
}
