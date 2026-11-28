<?php

namespace App\Filament\Clinica\Resources\Pacientes\Pages;

use App\Domain\Planos\LimitesDoPlano;
use App\Filament\Clinica\Resources\Pacientes\PacienteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPacientes extends ListRecords
{
    protected static string $resource = PacienteResource::class;

    public function getSubheading(): ?string
    {
        return LimitesDoPlano::resumoPacientes(auth()->user()->conta->loadMissing('plano'));
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Novo paciente')->icon('heroicon-o-plus'),
        ];
    }
}
