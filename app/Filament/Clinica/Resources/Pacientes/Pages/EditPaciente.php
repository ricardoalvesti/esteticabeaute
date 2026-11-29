<?php

namespace App\Filament\Clinica\Resources\Pacientes\Pages;

use App\Filament\Clinica\Resources\Pacientes\PacienteResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditPaciente extends EditRecord
{
    protected static string $resource = PacienteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->label('Excluir')->modalDescription('O paciente sai da lista, mas o histórico de atendimentos é preservado e pode ser restaurado.'),
            RestoreAction::make()->label('Restaurar'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return PacienteResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
