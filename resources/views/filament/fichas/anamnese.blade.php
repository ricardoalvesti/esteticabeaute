<x-filament-panels::page>
    @include('filament.fichas.alertas', ['ficha' => $this->ficha()])

    <form wire:submit.prevent="salvar" class="space-y-6">
        {{ $this->form }}
    </form>
</x-filament-panels::page>
