<x-filament-panels::page>
    <p style="opacity:.75;max-width:46rem">Aqui você acompanha o que mudou no E&amp;S a cada versão, em linguagem simples. A mais nova fica no topo.</p>

    @foreach ($this->getVersoes() as $i => $v)
        <x-filament::section :compact="false">
            <x-slot name="heading">
                Versão {{ $v['numero'] }} <span style="opacity:.6;font-weight:500">· {{ $v['data'] }}</span>
                @if ($i === 0)<span class="notas-selo">Atual</span>@endif
            </x-slot>
            <div class="notas-versao ajuda-conteudo">{!! $v['html'] !!}</div>
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
