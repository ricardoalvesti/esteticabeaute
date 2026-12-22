@php
    use App\Domain\Financeiro\PacoteFluxo;
    use App\Support\Fuso;
@endphp
@forelse ($usos as $uso)
    <div class="es-linha">
        <span class="es-hora">{{ $uso->usada_em->format('d/m/Y') }}</span>
        <span class="es-quem">
            @if ($uso->atendimento)
                Atendimento das {{ $uso->atendimento->data_hora->format('H:i') }}
            @elseif (in_array($uso->motivo_estorno, [PacoteFluxo::ALTERADO, PacoteFluxo::EXCLUIDO], true))
                De um atendimento excluído
            @else
                Baixa dada à mão
            @endif
            <small>Por {{ $uso->registradaPor?->name ?? '—' }}</small>
            @if ($uso->estornada_em)
                <small>Desfeita em {{ Fuso::local($uso->estornada_em)->format('d/m/Y H:i') }} por {{ $uso->estornadaPor?->name ?? '—' }}: {{ $uso->motivo_estorno }}</small>
            @endif
        </span>
        <x-filament::badge :color="$uso->estornada_em ? 'gray' : 'success'">{{ $uso->estornada_em ? 'Desfeita' : 'Usada' }}</x-filament::badge>
    </div>
@empty
    <p class="es-vazio-texto">Nenhuma sessão usada ainda.</p>
@endforelse
