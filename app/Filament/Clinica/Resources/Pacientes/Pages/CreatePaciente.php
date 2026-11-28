<?php

namespace App\Filament\Clinica\Resources\Pacientes\Pages;

use App\Domain\Planos\LimitesDoPlano;
use App\Filament\Clinica\Resources\Pacientes\PacienteResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreatePaciente extends CreateRecord
{
    protected static string $resource = PacienteResource::class;

    protected static ?string $title = 'Novo paciente';

    /** Plano no limite: avisa na hora e volta para a lista, sem deixar preencher um cadastro que não será salvo. */
    public function mount(): void
    {
        $conta = auth()->user()->conta->loadMissing('plano');

        if (LimitesDoPlano::pacientesEsgotado($conta)) {
            Notification::make()->title('Limite de pacientes do plano atingido')->body(LimitesDoPlano::mensagemPacientes($conta))->danger()->persistent()->send();
            $this->redirect(PacienteResource::getUrl('index'));

            return;
        }

        parent::mount();
    }

    protected function getRedirectUrl(): string
    {
        return PacienteResource::getUrl('index');
    }
}
