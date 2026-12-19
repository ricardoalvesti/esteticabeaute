<?php

namespace App\Filament\Clinica\Widgets;

use App\Filament\Clinica\Pages\Ajuda;
use App\Filament\Clinica\Resources\Atendimentos\AtendimentoResource;
use App\Filament\Clinica\Resources\Pacientes\PacienteResource;
use Filament\Widgets\Widget;

/** Os caminhos mais usados a um toque: menos cliques, menos procura. */
class AtalhosRapidos extends Widget
{
    protected string $view = 'filament.widgets.atalhos-rapidos';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected static ?int $sort = 2;

    /** @return list<array{titulo: string, desc: string, icone: string, url: string, rose?: bool}> */
    public function getAtalhos(): array
    {
        return [
            ['titulo' => 'Novo atendimento', 'desc' => 'Agende ou registre agora', 'icone' => 'heroicon-o-plus-circle', 'url' => AtendimentoResource::getUrl('create'), 'rose' => true],
            ['titulo' => 'Novo paciente', 'desc' => 'Só nome e WhatsApp bastam', 'icone' => 'heroicon-o-user-plus', 'url' => PacienteResource::getUrl('create')],
            ['titulo' => 'Agenda de hoje', 'desc' => 'Quem vem hoje', 'icone' => 'heroicon-o-calendar-days', 'url' => AtendimentoResource::getUrl('index')],
            ['titulo' => 'Buscar paciente', 'desc' => 'Nome, CPF ou telefone', 'icone' => 'heroicon-o-magnifying-glass', 'url' => PacienteResource::getUrl('index')],
            ['titulo' => 'Ajuda', 'desc' => 'Manual passo a passo', 'icone' => 'heroicon-o-question-mark-circle', 'url' => Ajuda::getUrl()],
        ];
    }
}
