<?php

namespace App\Filament\Clinica\Pages;

use App\Filament\Clinica\Widgets\AgendaDeHoje;
use App\Filament\Clinica\Widgets\AtalhosRapidos;
use App\Filament\Clinica\Widgets\CabecalhoInicio;
use App\Filament\Clinica\Widgets\RetornosParaCombinar;
use App\Support\Fuso;
use BackedEnum;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

/** Tela inicial: como está o dia (resumo), quem é o próximo (agenda de hoje) e quem precisa de atenção (retornos e pendências). */
class Inicio extends Dashboard
{
    protected static string $routePath = '/inicio';

    protected static ?string $title = 'Início';

    protected static ?string $navigationLabel = 'Início';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?int $navigationSort = -10;

    public function getHeading(): string
    {
        $nome = str(auth()->user()->name)->replaceMatches('/^(dr|dra|prof|profa)\.?\s+/i', '');

        return 'Olá, '.$nome->before(' ').'!';
    }

    public function getSubheading(): ?string
    {
        return Fuso::agora()->translatedFormat('l, d \d\e F');
    }

    public function getWidgets(): array
    {
        return [CabecalhoInicio::class, AtalhosRapidos::class, AgendaDeHoje::class, RetornosParaCombinar::class];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 3];
    }
}
