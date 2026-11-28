<?php

namespace App\Filament\Clinica\Pages;

use App\Domain\Ajuda\Manual;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/**
 * Ajuda: o manual do usuário (resources/ajuda/manual-do-usuario.md) por assunto, com busca.
 * Toda mudança visível no sistema exige atualizar esse manual (ver CLAUDE.md).
 */
class Ajuda extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    // Fica no rodapé do menu (hooks/rodape-menu), fora dos grupos.
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Ajuda';

    protected static ?string $slug = 'ajuda';

    protected string $view = 'filament.pages.ajuda';

    #[Url(as: 'secao')]
    public string $secao = '';

    public string $busca = '';

    /** @return array<string, array{titulo: string, html: string, texto: string}> */
    public function getSecoesFiltradas(): array
    {
        return Manual::padrao()->buscar($this->busca);
    }

    /** @return array{titulo: string, html: string, texto: string}|null */
    public function getSecaoAtual(): ?array
    {
        return Manual::padrao()->secoes()[$this->secao] ?? null;
    }

    public function getIntroducao(): string
    {
        return Manual::padrao()->introducaoHtml();
    }
}
