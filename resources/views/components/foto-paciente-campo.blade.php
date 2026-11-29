{{-- Foto no formulário de edição: usa o componente da ficha. --}}
<div class="flex items-center gap-4">
    <x-foto-paciente :paciente="$getRecord()" :tamanho="96" />
    <div class="text-sm text-gray-600 dark:text-gray-300">
        <div class="font-semibold text-gray-950 dark:text-white">Foto do paciente</div>
        <div>Toque na foto para tirar uma nova ou enviar um arquivo.</div>
    </div>
</div>
