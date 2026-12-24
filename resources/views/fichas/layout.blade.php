<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('titulo') · Harmonisys</title>
    <link rel="icon" href="{{ asset('img/favicon.svg').'?v=3' }}">
    <style>
        :root { --pri: #322d30; --onpri: #ffeee7; --cobre: #8c4a33; --perigo: #b3263f; --texto: #221f20; --suave: #564e4e; --borda: #ddd5d2; }
        * { box-sizing: border-box; }
        html { background: #f3f0ef; }
        body::before { content: ""; position: fixed; inset: 0; z-index: -1; background: radial-gradient(90% 55% at 8% 4%, rgb(220 161 138 / 62%), transparent 72%), radial-gradient(90% 60% at 100% 30%, rgb(223 181 163 / 85%), transparent 72%), radial-gradient(90% 50% at 46% 108%, rgb(238 220 212 / 95%), transparent 72%); }
        body { margin: 0; font-family: Figtree, system-ui, sans-serif; color: var(--texto); font-size: 17px; line-height: 1.6; }
        main { max-width: 760px; margin: 0 auto; padding: 28px 20px 48px; }
        .clinica { color: var(--suave); font-weight: 600; font-size: .9rem; }
        h1 { font-size: 1.9rem; font-weight: 500; line-height: 1.12; text-wrap: balance; margin: 6px 0; }
        .suave { color: var(--suave); }
        .texto { border: 1px solid #fff; background: rgb(255 255 255 / 82%); border-radius: 28px; padding: 18px 22px; white-space: pre-line; font-size: 1rem; margin: 16px 0; }
        label.aceite { display: flex; gap: 14px; align-items: flex-start; min-height: 44px; padding: 10px 0; }
        label.aceite input { width: 28px; height: 28px; flex: none; accent-color: var(--pri); }
        label.opcional { border: 1px dashed #a08f88; border-radius: 20px; padding: 14px; }
        .quadro { position: relative; background: #fff; border: 2px dashed var(--pri); border-radius: 24px; margin: 8px 0 16px; }
        .quadro canvas { display: block; width: 100%; height: 190px; touch-action: none; cursor: crosshair; }
        .quadro button { position: absolute; right: 8px; top: 8px; }
        button, .botao { font: inherit; min-height: 48px; border-radius: 99px; border: 1px solid var(--borda); background: #fff; padding: 10px 20px; cursor: pointer; text-decoration: none; color: inherit; display: inline-block; }
        .principal { background: var(--pri); border-color: var(--pri); color: var(--onpri); font-weight: 600; width: 100%; min-height: 56px; padding-block: 14px; text-align: center; }
        .perigo { background: var(--perigo); border-color: var(--perigo); color: #fff; }
        button:disabled { opacity: .6; cursor: default; }
        input[type=text], input[type=password] { font: inherit; width: 100%; min-height: 48px; border: 1px solid var(--borda); border-radius: 16px; padding: 10px 14px; background: #fff; }
        .erro { background: #fbe8ee; color: #8c2340; border-radius: 20px; padding: 12px 16px; font-weight: 600; }
        :focus-visible { outline: 3px solid var(--cobre); outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <div class="clinica">{{ $ficha->conta->nome }}</div>
    @yield('conteudo')
</main>
</body>
</html>
