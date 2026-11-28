<?php

namespace App\Filament\Clinica\Resources\Exames\Pages;

use App\Filament\Clinica\Resources\Exames\ExameResource;
use Filament\Resources\Pages\CreateRecord;

class CreateExame extends CreateRecord
{
    protected static string $resource = ExameResource::class;

    protected static ?string $title = 'Novo exame';

    protected function getRedirectUrl(): string
    {
        return ExameResource::getUrl('index');
    }
}
