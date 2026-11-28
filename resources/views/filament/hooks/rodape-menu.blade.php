{{-- Rodapé fixo do menu: Ajuda sempre à mostra e, logo abaixo, a versão e a data (leva às Notas da versão). --}}
@php
    $versao = \App\Domain\Ajuda\NotasDaVersao::padrao()->atual();
    $plataforma = $plataforma ?? false;
@endphp
<div class="rodape-menu">
    @unless ($plataforma)
        <ul class="fi-sidebar-group-items">
            <li class="fi-sidebar-item">
                <a href="{{ \App\Filament\Clinica\Pages\Ajuda::getUrl() }}" wire:navigate class="fi-sidebar-item-btn" title="Ajuda">
                    <x-filament::icon icon="heroicon-o-question-mark-circle" class="fi-sidebar-item-icon fi-size-lg" />
                    <span class="fi-sidebar-item-label">Ajuda</span>
                </a>
            </li>
        </ul>
    @endunless
    @if ($versao)
        <a href="{{ $plataforma ? '#' : \App\Filament\Clinica\Pages\NotasDaVersao::getUrl() }}" @unless ($plataforma) wire:navigate @endunless class="rodape-versao" title="Ver o que mudou em cada versão">
            Versão {{ $versao['numero'] }} · {{ $versao['data'] }}
        </a>
    @endif
</div>
<style>
    .rodape-menu { padding: .5rem .75rem .75rem; border-top: 1px solid rgba(128,128,128,.25); }
    .rodape-menu .fi-sidebar-group-items { list-style: none; margin: 0; padding: 0; }
    .rodape-versao { display: block; margin-top: .35rem; padding-inline: .75rem; font-size: .72rem; line-height: 1.3; opacity: .65; text-decoration: none; }
    .rodape-versao:hover { opacity: 1; text-decoration: underline; }
</style>
