<?php

namespace App\Filament\Plataforma\Widgets;

use App\Domain\Contas\Models\Conta;
use App\Domain\Contas\StatusConta;
use App\Support\Fuso;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Painel de vendas: a saúde da carteira de clientes em um olhar. */
class PainelVendas extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $porStatus = Conta::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $receita = (float) Conta::query()
            ->where('status', StatusConta::Ativa->value)
            ->join('planos', 'planos.id', '=', 'contas.plano_id')
            ->sum('planos.preco_mensal');

        $testesVencendo = Conta::query()
            ->where('status', StatusConta::Teste->value)
            ->whereBetween('teste_ate', [Fuso::hoje(), Fuso::hoje()->addDays(7)])
            ->count();

        return [
            Stat::make('Clínicas ativas', (int) ($porStatus[StatusConta::Ativa->value] ?? 0))
                ->description('clientes pagantes')
                ->descriptionIcon(Heroicon::OutlinedCheckBadge)
                ->color('success'),
            Stat::make('Em teste', (int) ($porStatus[StatusConta::Teste->value] ?? 0))
                ->description($testesVencendo.' terminam em até 7 dias')
                ->descriptionIcon(Heroicon::OutlinedClock)
                ->color('info'),
            Stat::make('Suspensas', (int) ($porStatus[StatusConta::Suspensa->value] ?? 0))
                ->description('sem acesso até reativar')
                ->descriptionIcon(Heroicon::OutlinedPause)
                ->color('warning'),
            Stat::make('Receita mensal recorrente', 'R$ '.number_format($receita, 2, ',', '.'))
                ->description('soma dos planos das clínicas ativas')
                ->descriptionIcon(Heroicon::OutlinedBanknotes)
                ->color('accent'),
        ];
    }
}
