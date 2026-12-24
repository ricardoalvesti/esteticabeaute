{{-- Barra inferior para celular e tablet: as 4 ações mais usadas a um toque, mais o botão "+" de novo atendimento. --}}
@php
    use App\Filament\Clinica\Pages\Inicio;
    use App\Filament\Clinica\Resources\Atendimentos\AtendimentoResource;
    use App\Filament\Clinica\Resources\Pacientes\PacienteResource;

    $rota = request()->route()?->getName() ?? '';
@endphp
@auth
    <nav class="es-navmovel" aria-label="Atalhos">
        <a href="{{ Inicio::getUrl() }}" wire:navigate @class(['ativo' => str_contains($rota, 'pages.inicio')])>
            <x-filament::icon icon="heroicon-o-home" class="h-6 w-6" />
            Início
        </a>
        <a href="{{ PacienteResource::getUrl('index') }}" wire:navigate @class(['ativo' => str_contains($rota, 'pacientes')])>
            <x-filament::icon icon="heroicon-o-users" class="h-6 w-6" />
            Pacientes
        </a>
        <a href="{{ AtendimentoResource::getUrl('create') }}" wire:navigate class="mais" aria-label="Novo atendimento">
            <x-filament::icon icon="heroicon-o-plus" class="h-7 w-7" />
        </a>
        <a href="{{ \App\Filament\Clinica\Pages\Agenda::getUrl() }}" wire:navigate @class(['ativo' => str_ends_with($rota, 'pages.agenda') || str_contains($rota, 'atendimentos')])>
            <x-filament::icon icon="heroicon-o-calendar-days" class="h-6 w-6" />
            Agenda
        </a>
        <a href="{{ \App\Filament\Clinica\Pages\Ajuda::getUrl() }}" wire:navigate @class(['ativo' => str_contains($rota, 'ajuda')])>
            <x-filament::icon icon="heroicon-o-question-mark-circle" class="h-6 w-6" />
            Ajuda
        </a>
    </nav>
@endauth
