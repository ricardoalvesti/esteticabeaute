<?php

namespace App\Filament\Clinica\Resources\Protocolos\Pages;

use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Protocolos\Models\Acompanhamento;
use App\Domain\Protocolos\Models\Protocolo;
use App\Filament\Clinica\Resources\Protocolos\AcompanhamentoResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class CreateAcompanhamento extends CreateRecord
{
    protected static string $resource = AcompanhamentoResource::class;

    protected static ?string $title = 'Iniciar protocolo';

    protected function getCreateFormAction(): \Filament\Actions\Action
    {
        return parent::getCreateFormAction()->label('Iniciar e criar agenda');
    }

    protected function getCreateAnotherFormAction(): \Filament\Actions\Action
    {
        return parent::getCreateAnotherFormAction()->hidden();
    }

    /** A agenda das etapas é criada junto, pelo domínio. */
    protected function handleRecordCreation(array $data): Model
    {
        return Acompanhamento::iniciar(
            Paciente::findOrFail($data['paciente_id']),
            Protocolo::findOrFail($data['protocolo_id']),
            Carbon::parse($data['iniciado_em']),
            $data['profissional_id'] ?? null,
            $data['observacoes'] ?? null,
        );
    }

    protected function getRedirectUrl(): string
    {
        return AcompanhamentoResource::getUrl('view', ['record' => $this->record]);
    }
}
