<?php

namespace App\Filament\Clinica\Resources\Exames\Pages;

use App\Filament\Clinica\Resources\Exames\ResultadoExameResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditResultadoExame extends EditRecord
{
    protected static string $resource = ResultadoExameResource::class;

    protected static ?string $title = 'Resultado de exame';

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Excluir')];
    }

    protected function getRedirectUrl(): string
    {
        return ResultadoExameResource::getUrl('index');
    }
}
