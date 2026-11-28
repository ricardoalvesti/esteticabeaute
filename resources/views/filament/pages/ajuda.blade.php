<x-filament-panels::page>
    @php($secoes = $this->getSecoesFiltradas())
    @php($atual = $this->getSecaoAtual())

    <div class="ajuda-grade">
        <aside class="ajuda-lateral">
            <x-filament::input.wrapper>
                <x-filament::input type="search" wire:model.live.debounce.300ms="busca" placeholder="Buscar na ajuda..." />
            </x-filament::input.wrapper>

            <nav class="ajuda-indice" aria-label="Assuntos da ajuda">
                @forelse ($secoes as $id => $s)
                    <button type="button" wire:click="$set('secao', '{{ $id }}')" wire:key="sec-{{ $id }}"
                        class="ajuda-item {{ $id === $secao ? 'ajuda-item-ativo' : '' }}">
                        {{ $s['titulo'] }}
                    </button>
                @empty
                    <p class="ajuda-vazio">Nada encontrado para "{{ $busca }}".</p>
                @endforelse
            </nav>
        </aside>

        <x-filament::section>
            <article class="ajuda-conteudo">
                @if ($atual)
                    <h2>{{ $atual['titulo'] }}</h2>
                    {!! $atual['html'] !!}
                @else
                    {!! $this->getIntroducao() !!}
                    <p class="ajuda-vazio">Escolha um assunto ao lado ou use a busca.</p>
                @endif
            </article>
        </x-filament::section>
    </div>
</x-filament-panels::page>
