<?php

namespace App\Filament\Clinica\Widgets;

use App\Domain\Inicio\PainelInicio;
use App\Filament\Clinica\Resources\Pacientes\PacienteResource;
use Filament\Widgets\Widget;
use Livewire\Attributes\On;

/** Resumo do dia em uma frase e busca de paciente. */
class CabecalhoInicio extends Widget
{
    protected string $view = 'filament.widgets.inicio.cabecalho';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    #[On('es-inicio-atualizar')]
    public function atualizar(): void {}

    protected function getViewData(): array
    {
        $hoje = app(PainelInicio::class)->hoje();
        $proximo = $hoje['pendentes']->first();

        return [
            'total' => $hoje['pendentes']->count() + $hoje['feitos']->count(),
            'feitos' => $hoje['feitos']->count(),
            'proximo' => $proximo?->data_hora->format('H:i'),
            'urlBusca' => PacienteResource::getUrl('index'),
        ];
    }
}
