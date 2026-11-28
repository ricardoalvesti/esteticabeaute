<?php

namespace App\Filament\Clinica\Resources\Suplementacao\Pages;

use App\Filament\Clinica\Resources\Suplementacao\SuplementoResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSuplemento extends CreateRecord
{
    protected static string $resource = SuplementoResource::class;

    protected static ?string $title = 'Novo suplemento';

    protected function getRedirectUrl(): string
    {
        return SuplementoResource::getUrl('index');
    }
}
