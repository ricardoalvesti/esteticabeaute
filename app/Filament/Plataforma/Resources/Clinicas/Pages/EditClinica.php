<?php

namespace App\Filament\Plataforma\Resources\Clinicas\Pages;

use App\Filament\Plataforma\Resources\Clinicas\ClinicaResource;
use Filament\Resources\Pages\EditRecord;

class EditClinica extends EditRecord
{
    protected static string $resource = ClinicaResource::class;

    protected function getRedirectUrl(): string
    {
        return ClinicaResource::getUrl('index');
    }
}
