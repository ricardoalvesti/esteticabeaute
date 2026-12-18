<x-filament-panels::page>
    @php($grupos = $this->getGrupos())
    @php($atual = $this->getVersaoAtual())
    @php($vizinhas = $this->getVizinhas())

    <div class="ajuda-conteudo nv-intro">{!! $this->getIntroducao() !!}</div>

    <div class="ajuda-grade">
        <aside class="ajuda-lateral">
            <x-filament::input.wrapper>
                <x-filament::input type="search" wire:model.live.debounce.300ms="busca" placeholder="Buscar nas notas..." />
            </x-filament::input.wrapper>

            <nav class="ajuda-indice" aria-label="Versões do sistema">
                @forelse ($grupos as $mes => $versoes)
                    <div class="nv-grupo" wire:key="mes-{{ $mes }}">{{ $mes }}</div>
                    @foreach ($versoes as $v)
                        <button type="button" wire:click="irPara('{{ $v['numero'] }}')" wire:key="ver-{{ $v['numero'] }}"
                            class="ajuda-item {{ $atual && $v['numero'] === $atual['numero'] ? 'ajuda-item-ativo' : '' }}">
                            Versão {{ $v['numero'] }}
                            @if ($this->ehMaisNova($v))<span class="notas-selo">atual</span>@endif
                            <span class="nv-data">{{ $v['data'] }}</span>
                        </button>
                    @endforeach
                @empty
                    <p class="ajuda-vazio">Nada encontrado para "{{ $busca }}".</p>
                @endforelse
            </nav>
        </aside>

        @if ($atual)
            <x-filament::section wire:key="versao-{{ $atual['numero'] }}">
                <x-slot name="heading">
                    Versão {{ $atual['numero'] }}
                    @if ($this->ehMaisNova($atual))<span class="notas-selo">atual</span>@endif
                </x-slot>
                <x-slot name="description">Liberada em {{ $atual['data'] }}</x-slot>

                <article class="notas-versao ajuda-conteudo">{!! $atual['html'] !!}</article>

                <div class="nv-nav">
                    @if ($vizinhas['anterior'])
                        <x-filament::button color="gray" outlined size="sm" wire:click="irPara('{{ $vizinhas['anterior']['numero'] }}')">← Versão {{ $vizinhas['anterior']['numero'] }}</x-filament::button>
                    @else
                        <span></span>
                    @endif
                    @if ($vizinhas['proxima'])
                        <x-filament::button color="gray" outlined size="sm" wire:click="irPara('{{ $vizinhas['proxima']['numero'] }}')">Versão {{ $vizinhas['proxima']['numero'] }} →</x-filament::button>
                    @endif
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
