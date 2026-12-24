{{-- Rodapé fixo do menu: Ajuda sempre à mostra e, logo abaixo, a versão e a data (leva às Notas da versão). --}}
@php
    $versao = \App\Domain\Ajuda\NotasDaVersao::padrao()->atual();
    $plataforma = $plataforma ?? false;
    $naAjuda = ! $plataforma && request()->routeIs('filament.clinica.pages.ajuda');
    $naVersao = ! $plataforma && request()->routeIs('filament.clinica.pages.notas-da-versao');
@endphp
<div class="rodape-menu">
    @unless ($plataforma)
        <ul class="fi-sidebar-group-items">
            <li @class(['fi-sidebar-item', 'fi-sidebar-item-has-url', 'fi-active' => $naAjuda, 'fi-sidebar-item-active' => $naAjuda])>
                <a href="{{ \App\Filament\Clinica\Pages\Ajuda::getUrl() }}" wire:navigate class="fi-sidebar-item-btn" title="Ajuda" @if ($naAjuda) aria-current="page" @endif>
                    <x-filament::icon icon="heroicon-o-question-mark-circle" class="fi-sidebar-item-icon fi-size-lg" />
                    <span class="fi-sidebar-item-label">Ajuda</span>
                </a>
            </li>
        </ul>
    @endunless
    @if ($versao)
        <a href="{{ $plataforma ? '#' : \App\Filament\Clinica\Pages\NotasDaVersao::getUrl() }}" @unless ($plataforma) wire:navigate @endunless @class(['rodape-versao', 'rodape-versao-ativa' => $naVersao]) title="Ver o que mudou em cada versão">
            Harmonisys · Versão {{ $versao['numero'] }} · {{ $versao['data'] }}
        </a>
    @endif
</div>
<style>
    .rodape-menu { padding: .5rem .75rem .75rem; border-top: 1px solid rgba(128,128,128,.25); }
    .rodape-menu .fi-sidebar-group-items { list-style: none; margin: 0; padding: 0; }
    .rodape-versao { display: flex; align-items: center; min-height: 2.75rem; padding-inline: .75rem; font-size: .82rem; color: var(--es-mut); text-decoration: none; }
    .rodape-versao:hover, .rodape-versao-ativa { text-decoration: underline; }
</style>
