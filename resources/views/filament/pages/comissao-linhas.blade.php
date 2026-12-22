@php use App\Support\Dinheiro; @endphp
@foreach ($linhas as $l)
    <div class="es-linha">
        <span class="es-quem">{{ $l['descricao'] }}<small>{{ $l['data']->format('d/m/Y') }}</small></span>
        <strong>{{ Dinheiro::formatar($l['valor']) }}</strong>
    </div>
@endforeach
