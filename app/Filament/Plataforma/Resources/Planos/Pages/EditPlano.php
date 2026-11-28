<?php

namespace App\Filament\Plataforma\Resources\Planos\Pages;

use App\Filament\Plataforma\Resources\Planos\PlanoResource;
use Filament\Resources\Pages\EditRecord;

class EditPlano extends EditRecord
{
    protected static string $resource = PlanoResource::class;

    protected function getRedirectUrl(): string
    {
        return PlanoResource::getUrl('index');
    }
}
