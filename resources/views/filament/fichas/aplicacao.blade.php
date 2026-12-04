@php
    use App\Domain\Fichas\FichaFluxo;
    use App\Filament\Clinica\Resources\Atendimentos\AtendimentoResource;
    use App\Filament\Clinica\Resources\Fichas\FichaResource;

    $ficha = $this->ficha();
@endphp
<x-filament-panels::page>
    @include('filament.fichas.alertas', ['ficha' => $ficha])

    @if ($this->mostraFormulario())
        <form wire:submit="salvar" class="space-y-6">
            {{ $this->form }}

            <x-filament::button type="submit" size="lg">{{ $this->porSessoes() ? 'Salvar sessão' : 'Salvar aplicação' }}</x-filament::button>
        </form>

        @if (($mapa = $this->mapa()) && ! empty($mapa->fotos_etiquetas) && $mapa->usaRastreio($ficha->copia_modelo))
            <x-filament::section heading="Fotos das etiquetas">
                <div class="flex flex-wrap gap-3">
                    @foreach ($mapa->fotos_etiquetas as $n => $caminho)
                        <a href="{{ route('fichas.etiqueta', [$ficha->id, $mapa->id, $n]) }}" target="_blank">
                            <img src="{{ route('fichas.etiqueta', [$ficha->id, $mapa->id, $n]) }}?v={{ $mapa->updated_at->timestamp }}" alt="Etiqueta {{ $n }}" class="rounded-lg border border-gray-200" style="height: 8rem; width: auto">
                        </a>
                    @endforeach
                </div>
            </x-filament::section>
        @endif
    @else
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            @foreach ($this->sessoes() as $n => $mapa)
                <x-filament::section :heading="$n.'ª sessão'">
                    <div class="space-y-2 text-sm">
                        @if ($mapa)
                            <p><strong>{{ $mapa->aplicada_em->format('d/m/Y') }}</strong> · {{ $mapa->totalFormatado() }}</p>
                            <p>{{ $mapa->rastreio['sessao']['regiao'] ?? '' }}</p>
                            <p class="text-gray-500">Lote {{ $mapa->lote ?: '—' }} · validade {{ $mapa->validade?->format('m/Y') ?? '—' }}</p>
                        @else
                            <p class="text-gray-500">Ainda não realizada.</p>
                        @endif
                        <div class="flex flex-wrap gap-2">
                            <x-filament::button tag="a" :href="FichaResource::getUrl('aplicacao', ['record' => $ficha, 'sessao' => $n])" :color="$mapa ? 'gray' : 'primary'">{{ $mapa ? 'Abrir' : 'Registrar' }}</x-filament::button>
                            @unless ($mapa)
                                <x-filament::button tag="a" color="gray" :href="AtendimentoResource::getUrl('create', ['paciente' => $ficha->paciente_id])">Agendar</x-filament::button>
                            @endunless
                        </div>
                    </div>
                </x-filament::section>
            @endforeach
        </div>

        @if (($proxima = count($this->sessoes()) + 1) <= FichaFluxo::MAX_SESSOES)
            <div><x-filament::button tag="a" color="gray" icon="heroicon-o-plus" :href="FichaResource::getUrl('aplicacao', ['record' => $ficha, 'sessao' => $proxima])">Adicionar sessão</x-filament::button></div>
        @endif
    @endif
</x-filament-panels::page>
