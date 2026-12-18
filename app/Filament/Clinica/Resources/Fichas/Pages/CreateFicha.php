<?php

namespace App\Filament\Clinica\Resources\Fichas\Pages;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Pacientes\Models\Paciente;
use App\Filament\Clinica\Resources\Fichas\FichaResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateFicha extends CreateRecord
{
    protected static string $resource = FichaResource::class;

    protected static ?string $title = 'Nova ficha';

    protected static bool $canCreateAnother = false;

    /** Vindo do paciente ou do atendimento, já chega preenchida. */
    protected function afterFill(): void
    {
        $atendimento = Atendimento::with('procedimento')->find((int) request()->query('atendimento'));
        $modelo = $atendimento?->procedimento?->ficha_modelo_id;

        $this->data['atendimento_id'] = $atendimento?->id;
        $this->data['paciente_id'] = $atendimento?->paciente_id ?? (Paciente::find((int) request()->query('paciente'))?->id);
        $this->data['ficha_modelo_id'] = $modelo && FichaModelo::whereKey($modelo)->where('ativo', true)->exists() ? $modelo : null;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $paciente = Paciente::findOrFail($data['paciente_id']);
        $atendimento = Atendimento::where('paciente_id', $paciente->id)->find($data['atendimento_id'] ?? null);

        $modelo = FichaModelo::findOrFail($data['ficha_modelo_id']);
        $base = ! empty($data['reaproveitar']) ? FichaFluxo::ultimaAnamnese($paciente, $modelo) : null;

        return FichaFluxo::criar($paciente, $modelo, $atendimento, auth()->user(), $base);
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Começar anamnese');
    }

    protected function getRedirectUrl(): string
    {
        return FichaResource::getUrl('anamnese', ['record' => $this->getRecord()]);
    }
}
