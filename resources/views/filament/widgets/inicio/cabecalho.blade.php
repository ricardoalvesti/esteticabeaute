<x-filament-widgets::widget>
    <div class="es-inicio-topo">
        <p class="es-inicio-resumo">
            @if ($total === 0)
                Hoje a agenda está livre.
            @else
                Hoje: <strong>{{ $total }} {{ $total === 1 ? 'atendimento' : 'atendimentos' }}</strong>
                · {{ $feitos }} já {{ $feitos === 1 ? 'resolvido' : 'resolvidos' }}
                @if ($proximo) · próximo às <strong>{{ $proximo }}</strong> @endif
            @endif
        </p>
        <form method="get" action="{{ $urlBusca }}" class="es-inicio-busca" role="search">
            <x-filament::icon icon="heroicon-o-magnifying-glass" class="h-5 w-5" />
            <input type="search" name="search" placeholder="Buscar paciente (nome, CPF ou telefone)" aria-label="Buscar paciente">
        </form>
    </div>
</x-filament-widgets::widget>
