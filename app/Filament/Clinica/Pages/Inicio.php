<?php

namespace App\Filament\Clinica\Pages;

use App\Filament\Clinica\Widgets\AtalhosRapidos;
use App\Filament\Clinica\Widgets\ProximosAtendimentos;
use App\Filament\Clinica\Widgets\ResumoClinica;
use App\Filament\Clinica\Widgets\RetornosAVencer;
use App\Support\Fuso;
use BackedEnum;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

/** Tela inicial: o que fazer agora (atalhos), como está o dia (números) e quem precisa de atenção (agenda e retornos). */
class Inicio extends Dashboard
{
    protected static string $routePath = '/';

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
        return [AtalhosRapidos::class, ResumoClinica::class, ProximosAtendimentos::class, RetornosAVencer::class];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'lg' => 2];
    }
}
