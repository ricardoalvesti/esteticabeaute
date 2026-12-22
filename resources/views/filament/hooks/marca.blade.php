{{-- Marca E&S: ícone + nome. Variável $nome opcional (ex.: "Plataforma"). --}}
<div class="es-marca" style="display:flex;align-items:center;gap:.65rem;line-height:1.1;text-align:start">
    <img src="{{ asset('img/logo.svg').'?v=2' }}" alt="" width="40" height="40" style="border-radius:.8rem">
    <div>
        <div style="font-weight:600;font-size:1.3rem;letter-spacing:-.01em">E&amp;S</div>
        <div class="es-marca-sub" style="font-size:.68rem;font-weight:600;letter-spacing:.06em;text-transform:uppercase;opacity:.8">
            {{ $nome ?? 'Estética e Saúde' }}
        </div>
    </div>
</div>
