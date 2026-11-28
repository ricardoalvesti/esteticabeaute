<?php

namespace App\Filament\Plataforma\Resources\Planos\Pages;

use App\Filament\Plataforma\Resources\Planos\PlanoResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePlano extends CreateRecord
{
    protected static string $resource = PlanoResource::class;

    protected static ?string $title = 'Novo plano';

    protected function getRedirectUrl(): string
    {
        return PlanoResource::getUrl('index');
    }
}
