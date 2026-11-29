{{-- Painel de apresentação da tela de entrada (lado esquerdo). Estilo só desta tela: layout dividido via :has() no .fi-simple-layout. --}}
@php
    $plataforma = $plataforma ?? false;
    $notas = \App\Domain\Ajuda\NotasDaVersao::padrao();
    $versaoAtual = $notas->atual();
    $destaques = $notas->destaquesAtual();
@endphp
<style>
    .fi-simple-layout:has(.es-hero) { display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(0, .85fr); grid-template-rows: 1fr auto; align-items: stretch; min-height: 100vh; }
    .fi-simple-layout:has(.es-hero) > .fi-simple-main-ctn { grid-column: 2; grid-row: 1; background: #f4f6f3; }
    .dark .fi-simple-layout:has(.es-hero) > .fi-simple-main-ctn { background: #0f1614; }
    .fi-simple-layout:has(.es-hero) > :not(.es-hero):not(.fi-simple-main-ctn) { grid-column: 2; }
    .es-hero { grid-column: 1; grid-row: 1 / span 2; position: relative; overflow: hidden; color: #fff; padding: 2.2rem 2.4rem 2rem; display: flex; flex-direction: column; gap: 1.1rem;
               background: linear-gradient(150deg, #072b27 0%, #0d3a35 55%, #145a52 100%); }
    .es-hero.bk { background: linear-gradient(150deg, #140e1b 0%, #1d1626 55%, #3a2147 100%); }
    .es-hero > svg.es-grade { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
    .es-hero > *:not(svg.es-grade) { position: relative; z-index: 1; }
    .es-topo { display: flex; align-items: center; justify-content: space-between; gap: .75rem; }
    .es-marca { display: flex; align-items: center; gap: .65rem; font-size: 1.05rem; font-weight: 700; }
    .es-marca img { width: 2.2rem; height: 2.2rem; border-radius: .7rem; flex: none; }
    .es-pilula { display: flex; align-items: center; gap: .45rem; font-size: .75rem; padding: .2rem .75rem; border-radius: 999px; border: 1px solid rgba(143, 217, 204, .5); color: #8fd9cc; }
    .es-hero.bk .es-pilula { border-color: rgba(242, 179, 195, .6); color: #f2b3c3; }
    .es-pilula u { width: .42rem; height: .42rem; border-radius: 50%; background: currentColor; animation: es-pisca 1.8s infinite; }
    @keyframes es-pisca { 50% { opacity: .25; } }
    .es-hero h2 { font-size: clamp(1.9rem, 2.8vw, 2.7rem); line-height: 1.08; font-weight: 700; letter-spacing: -.02em; max-width: 30rem; margin: .4rem 0 0; }
    .es-hero h2 span { color: #8fd9cc; }
    .es-hero.bk h2 span { color: #f2b3c3; }
    .es-lead { margin: .8rem 0 0; max-width: 30rem; color: rgba(255, 255, 255, .84); font-size: .98rem; line-height: 1.55; }
    .es-corpo { flex: 1 1 auto; display: grid; grid-template-columns: minmax(0, 1fr) minmax(11rem, 14rem); gap: .8rem; align-content: start; }
    .es-painel { background: rgba(255, 255, 255, .07); border: 1px solid rgba(255, 255, 255, .18); border-radius: 1rem; padding: .85rem 1rem; }
    .es-painel b { display: block; font-size: .95rem; }
    .es-painel p { margin: .15rem 0 0; font-size: .82rem; color: rgba(255, 255, 255, .76); line-height: 1.4; }
    .es-painel svg { display: block; width: 100%; height: auto; margin-top: .7rem; }
    .es-bento { display: grid; gap: .6rem; }
    .es-bento > div { background: rgba(255, 255, 255, .08); border: 1px solid rgba(255, 255, 255, .18); border-radius: .9rem; padding: .7rem .85rem; font-size: .8rem; color: rgba(255, 255, 255, .78); line-height: 1.35; }
    .es-bento b { display: block; font-size: .88rem; color: #fff; }
    .es-novidades { padding: .6rem .9rem; border-radius: .8rem; background: rgba(143, 217, 204, .1); border: 1px solid rgba(143, 217, 204, .35); font-size: .8rem; line-height: 1.4; color: rgba(255, 255, 255, .82); }
    .es-hero.bk .es-novidades { background: rgba(242, 179, 195, .1); border-color: rgba(242, 179, 195, .35); }
    .es-novidades b { color: #fff; }
    .es-selos { display: flex; flex-wrap: wrap; gap: .35rem; }
    .es-selos span { font-size: .7rem; padding: .15rem .55rem; border-radius: .4rem; background: rgba(255, 255, 255, .1); color: rgba(255, 255, 255, .9); }
    .es-capslock { display: flex; align-items: center; gap: .35rem; margin-top: .4rem; font-size: .78rem; font-weight: 600; color: #b45309; }
    .dark .es-capslock { color: #fbbf24; }
    @media (prefers-reduced-motion: reduce) { .es-pilula u { animation: none; } }
    @media (max-width: 1023px) {
        .fi-simple-layout:has(.es-hero) { display: flex; flex-direction: column; }
        .es-hero { padding: 1.4rem 1.3rem 1.2rem; gap: .6rem; }
        .es-corpo, .es-novidades, .es-selos, .es-lead, .es-pilula { display: none; }
        .es-hero h2 { font-size: 1.35rem; }
    }
</style>
<aside class="es-hero {{ $plataforma ? 'bk' : '' }}" aria-label="Apresentação do E&amp;S">
    <svg class="es-grade" aria-hidden="true" focusable="false">
        <defs><pattern id="es-g" width="28" height="28" patternUnits="userSpaceOnUse"><path d="M28 0H0V28" fill="none" stroke="#fff" stroke-opacity=".05"/></pattern></defs>
        <rect width="100%" height="100%" fill="url(#es-g)"/>
        <circle cx="86%" cy="10%" r="190" fill="{{ $plataforma ? '#c13d5c' : '#5fb8aa' }}" fill-opacity=".13"/>
        <circle cx="4%" cy="98%" r="160" fill="#fff" fill-opacity=".05"/>
    </svg>

    <div class="es-topo">
        <div class="es-marca"><img src="{{ asset('img/logo.svg') }}" alt="" width="36" height="36"> E&amp;S · Estética e Saúde</div>
        <div class="es-pilula"><u></u>{{ $plataforma ? 'Área administrativa' : 'Agenda · Exames · Protocolos' }}</div>
    </div>

    <div>
        @if ($plataforma)
            <h2>Gestão da plataforma <span>E&amp;S.</span></h2>
            <p class="es-lead">Clínicas, planos, suspensão e vendas em um só lugar. Esta área não é o sistema usado pelas clínicas.</p>
        @else
            <h2>Cuidar bem de quem cuida <span>das pessoas.</span></h2>
            <p class="es-lead">Agenda, ficha do paciente, exames e protocolos em um só lugar, simples no celular e no computador.</p>
        @endif
    </div>

    <div class="es-corpo">
        <div class="es-painel">
            <b>{{ $plataforma ? 'Clínicas e planos' : 'Agenda do dia' }}</b>
            <p>{{ $plataforma ? 'Criar, suspender e reativar clínicas, com limites por plano.' : 'Veja os atendimentos do dia, confirme e marque como realizado em um toque.' }}</p>
            <svg viewBox="0 0 300 76" aria-hidden="true" focusable="false">
                <g fill="#fff" fill-opacity=".14" stroke="#fff" stroke-opacity=".35">
                    <rect x="2" y="4" width="150" height="20" rx="6"/>
                    <rect x="2" y="28" width="196" height="20" rx="6" fill="{{ $plataforma ? '#c13d5c' : '#5fb8aa' }}" fill-opacity=".35"/>
                    <rect x="2" y="52" width="124" height="20" rx="6"/>
                </g>
                <g fill="#fff" font-size="11">
                    <text x="12" y="18">{{ $plataforma ? 'Clínica Aurora · ativa' : '09:00 · Marina D.' }}</text>
                    <text x="12" y="42">{{ $plataforma ? 'Clínica Bela · teste' : '10:30 · Carla L.' }}</text>
                    <text x="12" y="66">{{ $plataforma ? 'Clínica Sol · suspensa' : '14:00 · Paula R.' }}</text>
                </g>
            </svg>
        </div>
        <div class="es-bento">
            <div><b>{{ $plataforma ? 'Vendas' : 'Retornos' }}</b>{{ $plataforma ? 'MRR e clínicas ativas' : 'Quem precisa voltar' }}</div>
            <div><b>{{ $plataforma ? 'Isolamento' : 'Portal' }}</b>{{ $plataforma ? 'Dados separados por clínica' : 'O paciente confirma pelo link' }}</div>
            <div><b>{{ $plataforma ? 'LGPD' : 'Mapas' }}</b>{{ $plataforma ? 'Backup e acessos protegidos' : 'Aplicação e diluição' }}</div>
        </div>
    </div>

    @if ($versaoAtual && $destaques)
        <div class="es-novidades"><b>Novidades da versão {{ $versaoAtual['numero'] }}:</b> {{ implode(' · ', $destaques) }}</div>
    @endif

    <div class="es-selos"><span>LGPD</span><span>Agenda</span><span>Exames</span><span>Protocolos</span><span>Portal do paciente</span></div>
</aside>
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
