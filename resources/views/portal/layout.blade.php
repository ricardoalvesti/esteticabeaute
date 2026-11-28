<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>@yield('titulo', 'Meu espaço') · E&amp;S</title>
    <link rel="icon" href="{{ asset('img/logo.svg') }}" type="image/svg+xml">
    <style>
        :root {
            --sal: #2a7c71; --sal-claro: #e3f1ee; --rose: #c13d5c; --rose-claro: #fbe9ee;
            --texto: #26302d; --suave: #6b7068; --fundo: #f3f7f6; --card: #ffffff; --borda: #dfe8e5; --ok: #1f7a4d;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --sal: #4fb3a5; --sal-claro: #1d3430; --rose: #ec7d98; --rose-claro: #3a2229;
                --texto: #e6efec; --suave: #9baba5; --fundo: #101614; --card: #19211f; --borda: #2a3733; --ok: #5ccf97;
            }
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--fundo); color: var(--texto); font: 17px/1.55 "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .topo { background: var(--sal); color: #fff; padding: 18px 20px; }
        .topo .marca { display: flex; align-items: center; gap: .6rem; max-width: 640px; margin: 0 auto; font-weight: 800; }
        .topo img { border-radius: .6rem; }
        .topo small { display: block; font-weight: 500; opacity: .9; }
        main { max-width: 640px; margin: 0 auto; padding: 20px 16px 48px; }
        h1 { font-size: 1.6rem; margin: .2rem 0 .2rem; line-height: 1.2; }
        h2 { font-size: 1.1rem; margin: 28px 0 10px; color: var(--sal); }
        .sub { color: var(--suave); margin: 0 0 8px; }
        .card { background: var(--card); border: 1px solid var(--borda); border-radius: 20px; padding: 18px; margin-bottom: 12px; box-shadow: 0 2px 10px rgba(0,0,0,.04); }
        .quando { font-weight: 800; font-size: 1.15rem; }
        .meta { color: var(--suave); font-size: .95rem; }
        .selo { display: inline-block; border-radius: 999px; padding: 2px 12px; font-size: .85rem; font-weight: 700; }
        .selo.ok { background: var(--sal-claro); color: var(--ok); }
        .selo.aviso { background: var(--rose-claro); color: var(--rose); }
        .acoes { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 12px; }
        button, .btn { font: inherit; font-weight: 700; border: 0; border-radius: 14px; min-height: 48px; padding: 0 20px; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; }
        .btn-principal { background: var(--sal); color: #fff; }
        .btn-suave { background: var(--sal-claro); color: var(--sal); }
        .btn-rose { background: var(--rose-claro); color: var(--rose); }
        .btn-largo { width: 100%; }
        input[type=text], input[type=date], textarea, select { font: inherit; width: 100%; min-height: 48px; border: 1px solid var(--borda); border-radius: 12px; padding: 10px 12px; background: var(--card); color: var(--texto); }
        input[type=file] { width: 100%; padding: 10px 0; font: inherit; }
        label { display: block; font-weight: 700; font-size: .92rem; margin: 10px 0 4px; }
        details summary { cursor: pointer; font-weight: 700; color: var(--sal); min-height: 44px; display: flex; align-items: center; }
        .alerta { border-radius: 16px; padding: 14px 16px; margin-bottom: 14px; font-weight: 600; }
        .alerta.ok { background: var(--sal-claro); color: var(--ok); }
        .alerta.erro { background: var(--rose-claro); color: var(--rose); }
        ul.lista { list-style: none; padding: 0; margin: 8px 0 0; }
        ul.lista li { padding: 10px 0; border-top: 1px solid var(--borda); }
        ul.lista li:first-child { border-top: 0; }
        .preparo { color: var(--suave); font-size: .9rem; }
        footer { color: var(--suave); font-size: .88rem; text-align: center; padding: 8px 20px 40px; max-width: 640px; margin: 0 auto; }
        :focus-visible { outline: 3px solid var(--rose); outline-offset: 2px; }
    </style>
</head>
<body>
<div class="topo">
    <div class="marca">
        <img src="{{ asset('img/logo.svg') }}" alt="" width="40" height="40">
        <div>@yield('clinica', 'E&S')<small>Estética e Saúde</small></div>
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
