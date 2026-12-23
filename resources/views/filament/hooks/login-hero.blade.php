{{--
    Entrada do sistema. Na clínica, a lente com a flor da logo (só para quem ainda não entrou);
    no backoffice, apenas o cartão no centro. Estilo em theme.css, seção "Login".
--}}
@php
    $plataforma = $plataforma ?? false;
    $petala = 'M0 0C-34-30-30-82 0-104 30-82 34-30 0 0';
    // Camadas da flor, de trás para a frente: [ângulos, escala, cor, opacidade].
    $camadas = [
        [[-84, 84, -62, 62, -38, 38, -13, 13], 2.75, 'a', .42],
        [[-70, 70, -46, 46, -22, 22, 0], 2.3, 'b', .6],
        [[-54, 54, -28, 28], 1.8, 'c', .72],
        [[0], 1.95, 'c', .9],
    ];
    // Ao abrir a tela, o miolo se abre primeiro e as pétalas de trás e das pontas por último (atraso em segundos).
    $atraso = fn (int $camada, int $angulo): float => round((3 - $camada) * .13 + abs($angulo) * .0016, 2);
    $cores = ['a' => ['#b9674c', '#eab9a5'], 'b' => ['#cc8166', '#f8dccf'], 'c' => ['#e3a48c', '#fff3ec']];
@endphp
@if (! $plataforma && ! filament()->auth()->check())
    <div class="es-flor" aria-hidden="true">
        <svg viewBox="0 0 470 470" focusable="false">
            <defs>
                <radialGradient id="es-flor-fundo" cx=".5" cy=".62" r=".7"><stop offset="0" stop-color="#fff6f1"/><stop offset=".6" stop-color="#f3d9ce"/><stop offset="1" stop-color="#dfb5a3"/></radialGradient>
                @foreach ($cores as $id => [$base, $ponta])
                    <linearGradient id="es-flor-{{ $id }}" x1="0" y1="1" x2="0" y2="0"><stop offset="0" stop-color="{{ $base }}"/><stop offset="1" stop-color="{{ $ponta }}"/></linearGradient>
                @endforeach
            </defs>
            <rect width="470" height="470" fill="url(#es-flor-fundo)"/>
            <g transform="translate(235 368)" stroke="#fff" stroke-opacity=".5">
                @foreach ($camadas as $camada => [$angulos, $escala, $cor, $opacidade])
                    @foreach ($angulos as $angulo)
                        <path class="es-petala" style="--a:{{ $angulo }}deg;--e:{{ $escala }};--d:{{ $atraso($camada, $angulo) }}s" d="{{ $petala }}" transform="rotate({{ $angulo }}) scale({{ $escala }})" fill="url(#es-flor-{{ $cor }})" fill-opacity="{{ $opacidade }}" stroke-width="{{ round(1.1 / $escala, 2) }}"/>
                    @endforeach
                @endforeach
            </g>
        </svg>
    </div>
@endif
<script>
    (function () {
        // Aviso de Caps Lock no campo de senha.
        function capsLock(e) {
            var campo = e.target;
            if (!campo || !campo.matches || !campo.matches('.fi-simple-layout input[type="password"]') || typeof e.getModifierState !== 'function') { return; }
            var bloco = campo.closest('.fi-fo-field') || campo.parentElement;
            var aviso = bloco.querySelector('.es-capslock');
            if (!aviso) {
                aviso = document.createElement('div');
                aviso.className = 'es-capslock';
                aviso.setAttribute('role', 'status');
                aviso.textContent = '⚠ Caps Lock ligado';
                bloco.appendChild(aviso);
            }
            aviso.hidden = !e.getModifierState('CapsLock');
        }
        if (!window.esCapsLock) {
            window.esCapsLock = true;
            document.addEventListener('keydown', capsLock, true);
            document.addEventListener('keyup', capsLock, true);
        }
    })();
</script>
