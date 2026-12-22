@php
    use App\Domain\Estoque\TipoMovimento;
    use App\Support\Dinheiro;
    use App\Support\Fuso;
@endphp
@forelse ($movimentos as $m)
    @php $q = Dinheiro::doBanco($m->quantidade); @endphp
    <div class="es-linha">
        <span class="es-hora">{{ $m->dia->format('d/m/Y') }}</span>
        <span class="es-quem">
            {{ $m->tipo->getLabel() }}
            @if ($m->tipo === TipoMovimento::Aplicacao && $m->mapa?->paciente) · {{ $m->mapa->paciente->nome }} @endif
            @if ($m->vendaItem?->venda) · venda nº {{ $m->vendaItem->venda->numero }} @endif
            @if ($m->motivo) · {{ $m->motivo }} @endif
            <small>{{ $m->lote ? 'Lote '.($m->lote->lote ?? 'não informado') : 'Sem lote' }} · por {{ $m->registradoPor?->name ?? '—' }}</small>
            @if ($m->estornado_em)
                <small>Desfeito em {{ Fuso::local($m->estornado_em)->format('d/m/Y H:i') }}: {{ $m->motivo_estorno }}</small>
            @endif
        </span>
        <strong @if ($m->estornado_em) style="text-decoration: line-through" @endif>{{ $q > 0 ? '+' : '' }}{{ $produto->quantidade($q) }}</strong>
    </div>
@empty
    <p class="es-vazio-texto">Nada entrou nem saiu ainda.</p>
@endforelse
@if ($movimentos->count() === 50)
    <p class="es-mais">Só os 50 últimos aparecem aqui.</p>
@endif
