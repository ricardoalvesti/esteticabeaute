@php use App\Domain\Aplicacao\RostoAnatomico as R; @endphp

<x-filament-panels::page>
    <form wire:submit="salvar" class="space-y-6">
        <x-filament::section icon="heroicon-o-face-smile">
            <x-slot name="heading">Rostos do mapa</x-slot>
            <x-slot name="description">Toque nos rostos que a clínica quer usar nos próximos mapas de aplicação e nas fichas em branco.</x-slot>

            <div role="radiogroup" aria-label="Rostos do mapa" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); gap: 1rem; max-width: 48rem">
                @foreach (R::ROSTOS as $chave => $nome)
                    <label wire:key="rosto-{{ $chave }}" class="cursor-pointer rounded-xl bg-gray-50 dark:bg-white/5" x-data
                        :style="{ display: 'block', padding: '.75rem', outline: $wire.rosto === '{{ $chave }}' ? '3px solid var(--primary-600)' : '1px solid rgba(128, 128, 128, .35)' }">
                        <span class="flex min-h-11 items-center gap-2 text-sm font-medium">
                            <input type="radio" name="rosto" value="{{ $chave }}" wire:model="rosto" class="text-primary-600" style="width: 22px; height: 22px">
                            {{ $nome }}
                        </span>
                        <span style="display: grid; grid-template-columns: 1fr 1fr; gap: .5rem">
                            @foreach (['f' => 'feminino', 'm' => 'masculino'] as $s => $sexo)
                                <img src="{{ asset(R::caminhoFoto($s, $chave)) }}" alt="{{ $nome }}: rosto {{ $sexo }}" class="rounded-lg" style="width: 100%; aspect-ratio: {{ R::LARGURA }} / {{ R::ALTURA }}; object-fit: cover">
                            @endforeach
                        </span>
                    </label>
                @endforeach
            </div>

            <p class="text-sm text-gray-500 dark:text-gray-400" style="margin-top: 1rem">Os mapas já salvos continuam com o rosto em que foram marcados.</p>
        </x-filament::section>

        <x-filament::button type="submit" size="lg">Salvar configuração</x-filament::button>
    </form>
</x-filament-panels::page>
