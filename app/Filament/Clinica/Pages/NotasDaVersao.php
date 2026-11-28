<?php

namespace App\Filament\Clinica\Pages;

use App\Domain\Ajuda\NotasDaVersao as Notas;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** O que mudou em cada versão, em linguagem simples (resources/ajuda/notas-da-versao.md). */
class NotasDaVersao extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Notas da versão';

    protected static ?string $slug = 'notas-da-versao';

    protected string $view = 'filament.pages.notas-da-versao';

    /** @return list<array{numero: string, data: string, html: string}> */
    public function getVersoes(): array
    {
        return Notas::padrao()->versoes();
    }
}
