<x-filament-panels::page>
    <form wire:submit="salvar" class="space-y-6">
        {{ $this->form }}

        <x-filament::button type="submit" size="lg">Salvar configuração</x-filament::button>
    </form>

    <x-filament::section icon="heroicon-o-information-circle" icon-color="info">
        <x-slot name="heading">Como funciona</x-slot>
        <ul class="list-disc space-y-1 pl-5 text-sm">
            <li>O sistema verifica a agenda <strong>de hora em hora</strong> e monta a fila de lembretes.</li>
            <li>Só recebem lembrete pacientes que <strong>autorizaram o uso dos dados</strong> e não recusaram avisos.</li>
            <li><strong>E-mail</strong> sai sozinho. <strong>WhatsApp</strong> fica na fila para você enviar com um toque.</li>
            <li>Quem já voltou ou já tem horário marcado depois do atendimento não recebe aviso de retorno.</li>
        </ul>
    </x-filament::section>
</x-filament-panels::page>
