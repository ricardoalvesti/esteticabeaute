<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>@yield('titulo', 'Meu espaço') · Harmonisys</title>
    <link rel="icon" href="{{ asset('img/favicon.svg').'?v=3' }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('img/icone-180.png') }}?v=3">
    <style>
        :root {
            --pri: #322d30; --onpri: #ffeee7; --soft: #eedcd4; --acc: #dca18a; --cobre: #8c4a33;
            --ok-claro: #dcf2e4; --aviso: #7c3d06; --aviso-claro: #fdeccd; --erro: #8c2340; --erro-claro: #fbe8ee;
            --luz1: rgb(220 161 138 / 62%); --luz2: rgb(223 181 163 / 85%); --luz3: rgb(238 220 212 / 95%);
            --texto: #221f20; --suave: #564e4e; --fundo: #f3f0ef; --card: #ffffff; --vidro: rgb(255 255 255 / 76%); --borda: #ddd5d2; --ok: #136b34;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --pri: #ecb7a2; --onpri: #1d0f12; --soft: #474446; --cobre: #ecb7a2;
                --ok-claro: #14301f; --aviso: #fcd9a0; --aviso-claro: #3a2a10; --erro: #ffb3c4; --erro-claro: #3f1c27;
                --luz1: rgb(220 161 138 / 20%); --luz2: rgb(223 181 163 / 20%); --luz3: transparent;
                --texto: #f7e7e0; --suave: #d9cbc5; --fundo: #131111; --card: #1b191a; --vidro: rgb(27 25 26 / 80%); --borda: rgb(247 231 224 / 18%); --ok: #6ee7a0;
            }
        }
        * { box-sizing: border-box; }
        html { background: var(--fundo); }
        body::before { content: ""; position: fixed; inset: 0; z-index: -1; background: radial-gradient(90% 55% at 8% 4%, var(--luz1), transparent 72%), radial-gradient(90% 60% at 100% 30%, var(--luz2), transparent 72%), radial-gradient(90% 50% at 46% 108%, var(--luz3), transparent 72%); }
        body { margin: 0; color: var(--texto); font: 17px/1.55 Figtree, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .topo { padding: 20px 16px 4px; }
        .topo .marca { display: flex; align-items: center; gap: .6rem; max-width: 640px; margin: 0 auto; line-height: 1.2; flex-wrap: wrap; }
        .topo .marca strong { flex-basis: 100%; font-weight: 600; }
        @media (min-width: 560px) { .topo .marca strong { flex-basis: auto; margin-left: auto; } }
        .topo img { border-radius: 50%; }
        .topo small { display: block; font-size: .8rem; color: var(--suave); }
        main { max-width: 640px; margin: 0 auto; padding: 20px 16px 48px; }
        h1 { font-size: 1.8rem; font-weight: 500; margin: .2rem 0 .2rem; line-height: 1.12; text-wrap: balance; }
        h2 { font-size: 1.25rem; font-weight: 500; margin: 28px 0 10px; }
        .sub { color: var(--suave); margin: 0 0 8px; }
        .card { background: var(--vidro); border: 1px solid var(--vidro); border-radius: 28px; padding: 20px; margin-bottom: 14px; }
        .quando { font-weight: 600; font-size: 1.15rem; }
        .meta { color: var(--suave); font-size: .95rem; }
        .selo { display: inline-block; border-radius: 999px; padding: 2px 12px; font-size: .85rem; font-weight: 700; }
        .selo.ok { background: var(--ok-claro); color: var(--ok); }
        .selo.aviso { background: var(--aviso-claro); color: var(--aviso); }
        .acoes { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 12px; }
        button, .btn { font: inherit; font-weight: 600; border: 0; border-radius: 99px; min-height: 52px; padding: 0 20px; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; }
        .btn-principal { background: var(--pri); color: var(--onpri); }
        .btn-suave { background: var(--card); color: var(--texto); border: 1px solid var(--borda); }
        .btn-rose { background: var(--acc); color: #2b130b; }
        .btn-largo { width: 100%; }
        input[type=text], input[type=date], textarea, select { font: inherit; width: 100%; min-height: 48px; border: 1px solid var(--borda); border-radius: 16px; padding: 10px 14px; background: var(--card); color: var(--texto); }
        input[type=file] { width: 100%; padding: 10px 0; font: inherit; }
        label { display: block; font-weight: 700; font-size: .92rem; margin: 10px 0 4px; }
        details summary { cursor: pointer; font-weight: 600; color: var(--cobre); min-height: 44px; display: flex; align-items: center; }
        .alerta { border-radius: 20px; padding: 14px 16px; margin-bottom: 14px; font-weight: 600; }
        .alerta.ok { background: var(--ok-claro); color: var(--ok); }
        .alerta.erro { background: var(--erro-claro); color: var(--erro); }
        ul.lista { list-style: none; padding: 0; margin: 8px 0 0; }
        ul.lista li { padding: 10px 0; border-top: 1px solid var(--borda); }
        ul.lista li:first-child { border-top: 0; }
        .preparo { color: var(--suave); font-size: .9rem; }
        footer { color: var(--suave); font-size: .88rem; text-align: center; padding: 8px 20px 40px; max-width: 640px; margin: 0 auto; }
        :focus-visible { outline: 3px solid var(--cobre); outline-offset: 2px; }
    </style>
</head>
<body>
<div class="topo">
    <div class="marca">
        <img src="{{ asset('img/logo.svg').'?v=3' }}" alt="" width="40" height="40">
        <div>@include('partials.nome-harmonisys')<small>Estética &amp; Saúde</small></div>
        @hasSection('clinica')<strong>@yield('clinica')</strong>@endif
    </div>
</div>
<main>
    @if(session('ok'))<div class="alerta ok" role="status">{{ session('ok') }}</div>@endif
    @if($errors->any())<div class="alerta erro" role="alert">{{ $errors->first() }}</div>@endif
    @yield('conteudo')
</main>
<footer>@yield('rodape')</footer>
</body>
</html>
