<?php

namespace App\Filament\Clinica\Widgets;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Pacientes\Models\Paciente;
use App\Support\Fuso;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ResumoClinica extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $hoje = Atendimento::query()->whereDate('data_hora', Fuso::hoje());
        $agendadosHoje = (clone $hoje)->where('status', StatusAtendimento::Agendado->value)->count();
        $realizadosHoje = (clone $hoje)->where('status', StatusAtendimento::Realizado->value)->count();

        $retornos = Atendimento::query()
            ->whereBetween('retorno_previsto_em', [Fuso::hoje(), Fuso::hoje()->addDays(30)])
            ->count();

        return [
            Stat::make('Hoje na agenda', $agendadosHoje)
                ->description($realizadosHoje.' já realizado(s)')
                ->descriptionIcon(Heroicon::OutlinedCheckCircle)
                ->color('primary'),
            Stat::make('Pacientes ativos', Paciente::query()->where('ativo', true)->count())
                ->description('cadastrados na clínica')
                ->descriptionIcon(Heroicon::OutlinedUsers)
                ->color('gray'),
            Stat::make('Retornos nos próximos 30 dias', $retornos)
                ->description('manutenções a combinar com o paciente')
                ->descriptionIcon(Heroicon::OutlinedArrowPath)
                ->color('accent'),
        ];
    }
}
