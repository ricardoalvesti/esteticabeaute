<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('titulo') · E&amp;S</title>
    <link rel="icon" href="{{ asset('img/logo.svg') }}">
    <style>
        :root { --sal: #2a7c71; --rose: #c13d5c; --texto: #1f2a28; --suave: #5d6762; --borda: #dde1db; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Plus Jakarta Sans", system-ui, sans-serif; color: var(--texto); background: #fff; font-size: 17px; line-height: 1.6; }
        main { max-width: 760px; margin: 0 auto; padding: 28px 20px 48px; }
        .clinica { color: var(--sal); font-weight: 700; font-size: .9rem; }
        h1 { font-size: 1.7rem; line-height: 1.25; margin: 6px 0; }
        .suave { color: var(--suave); }
        .texto { border: 1px solid var(--borda); background: #fafbf9; border-radius: 18px; padding: 18px 22px; white-space: pre-line; font-size: 1rem; margin: 16px 0; }
        label.aceite { display: flex; gap: 14px; align-items: flex-start; min-height: 44px; padding: 10px 0; }
        label.aceite input { width: 28px; height: 28px; flex: none; accent-color: var(--sal); }
        label.opcional { border: 1px dashed var(--borda); border-radius: 14px; padding: 14px; }
        .quadro { position: relative; border: 2px dashed var(--sal); border-radius: 18px; margin: 8px 0 16px; }
        .quadro canvas { display: block; width: 100%; height: 190px; touch-action: none; cursor: crosshair; }
        .quadro button { position: absolute; right: 8px; top: 8px; }
        button, .botao { font: inherit; min-height: 48px; border-radius: 14px; border: 1px solid var(--borda); background: #fff; padding: 10px 18px; cursor: pointer; text-decoration: none; color: inherit; display: inline-block; }
        .principal { background: var(--sal); border-color: var(--sal); color: #fff; font-weight: 700; width: 100%; text-align: center; }
        .perigo { background: var(--rose); border-color: var(--rose); }
        button:disabled { opacity: .6; cursor: default; }
        input[type=text], input[type=password] { font: inherit; width: 100%; min-height: 48px; border: 1px solid var(--borda); border-radius: 12px; padding: 10px 12px; }
        .erro { background: #fbe8ee; color: #8c2340; border-radius: 14px; padding: 12px 16px; font-weight: 600; }
        :focus-visible { outline: 3px solid var(--rose); outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <div class="clinica">{{ $ficha->conta->nome }}</div>
    @yield('conteudo')
</main>
</body>
</html>
