{{-- No computador não há menu lateral: a versão (com link para as Notas da versão) fica no fim da página. --}}
@php
    $versao = \App\Domain\Ajuda\NotasDaVersao::padrao()->atual();
@endphp
@if ($versao && filament()->auth()->check())
    <div class="es-versao">
        @if ($plataforma ?? false)
            <span>Harmonisys · Versão {{ $versao['numero'] }} · {{ $versao['data'] }}</span>
        @else
            <a href="{{ \App\Filament\Clinica\Pages\NotasDaVersao::getUrl() }}" wire:navigate title="Ver o que mudou em cada versão">Harmonisys · Versão {{ $versao['numero'] }} · {{ $versao['data'] }}</a>
        @endif
    </div>
@endif
