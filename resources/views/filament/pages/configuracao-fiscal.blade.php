<x-filament-panels::page>
    <x-filament::section icon="heroicon-o-key">
        <x-slot name="heading">Certificado e CSC</x-slot>
        @php($cert = $this->certificadoAtual())
        @php($csc = $this->cscAtual())

        <p class="text-sm">
            @if ($cert)
                <strong>{{ $cert->titular }}</strong> · válido até {{ $cert->valido_ate?->format('d/m/Y') }}
                @if ($cert->valido_ate?->lt(\App\Support\Fuso::hoje()->addDays(30)))
                    <x-filament::badge color="warning">Vence em breve</x-filament::badge>
                @endif
            @else
                Nenhum certificado enviado.
            @endif
        </p>
        <p class="mt-1 text-sm">{{ $csc ? 'CSC guardado ('.$csc->titular.').' : 'CSC não informado.' }}</p>

        <div class="mt-4 flex flex-wrap gap-3">
            {{ $this->certificadoAction }}
            {{ $this->cscAction }}
        </div>
    </x-filament::section>

    <form wire:submit="salvar" class="space-y-6">
        {{ $this->form }}

        <x-filament::button type="submit" size="lg">Salvar configuração</x-filament::button>
    </form>

    <x-filament-actions::modals />
</x-filament-panels::page>
