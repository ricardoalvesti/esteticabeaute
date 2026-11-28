{{-- Marca E&S: ícone + nome. Variável $nome opcional (ex.: "Plataforma"). --}}
<div class="es-marca" style="display:flex;align-items:center;gap:.65rem;line-height:1.1">
    <img src="{{ asset('img/logo.svg') }}" alt="" width="40" height="40" style="border-radius:.8rem">
    <div>
        <div style="font-weight:800;font-size:1.15rem;letter-spacing:-.01em">E&amp;S</div>
        <div class="es-marca-sub" style="font-size:.68rem;font-weight:600;letter-spacing:.06em;text-transform:uppercase;opacity:.65">
            {{ $nome ?? 'Estética e Saúde' }}
        </div>
    </div>
</div>
