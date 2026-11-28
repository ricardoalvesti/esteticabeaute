<?php

namespace App\Filament\Clinica\Resources\Exames\Pages;

use App\Filament\Clinica\Resources\Exames\ResultadoExameResource;
use Filament\Resources\Pages\CreateRecord;

class CreateResultadoExame extends CreateRecord
{
    protected static string $resource = ResultadoExameResource::class;

    protected static ?string $title = 'Anexar resultado de exame';

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['enviado_por'] = auth()->id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return ResultadoExameResource::getUrl('index');
    }
}
