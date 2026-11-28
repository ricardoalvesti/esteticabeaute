<?php

namespace App\Filament\Clinica\Resources\Suplementacao\Pages;

use App\Filament\Clinica\Resources\Suplementacao\SintomaResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSintoma extends CreateRecord
{
    protected static string $resource = SintomaResource::class;

    protected static ?string $title = 'Novo sintoma';

    protected function getRedirectUrl(): string
    {
        return SintomaResource::getUrl('index');
    }
}
