{{-- Marca Harmonisys: flor + nome. Variável $nome opcional (ex.: "Plataforma"). --}}
<div class="es-marca" style="display:flex;align-items:center;gap:.65rem;line-height:1.1;text-align:start">
    <img src="{{ asset('img/logo.svg').'?v=3' }}" alt="" width="40" height="40" class="es-marca-flor">
    <div>
        @include('partials.nome-harmonisys')
        <div class="es-marca-sub" style="font-size:.78rem;font-weight:400;opacity:.85">{{ $nome ?? 'Estética & Saúde' }}</div>
    </div>
</div>
