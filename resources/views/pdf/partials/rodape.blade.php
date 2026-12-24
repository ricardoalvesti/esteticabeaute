{{-- Rodapé de todas as folhas. Página à parte para o conversor: não herda o estilo do documento e exige tamanho explícito. --}}
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <style>
        body { margin: 0; width: 100%; font-family: "Helvetica Neue", Arial, sans-serif; font-size: 9px; line-height: 1.45; color: #564e4e; }
        /* O conversor põe o rodapé em uma caixa flex: sem crescer, ele ficaria só com a largura do texto. */
        .rodape { flex: 1; margin: 0 .7in; padding-top: 5px; border-top: 1px solid #ddd5d2; display: flex; justify-content: space-between; gap: 12px; }
        .rodape b { color: #221f20; }
        .direita { text-align: right; white-space: nowrap; }
    </style>
</head>
<body>
    <div class="rodape">
        <div>Impresso em <b>{{ \App\Support\Fuso::agora()->format('d/m/Y \à\s H:i') }}</b>@if ($usuario = auth()->user()?->name) por <b>{{ $usuario }}</b>@endif<br>Documento com dados pessoais. Guarde com cuidado.</div>
        <div class="direita"><b>Página <span class="pageNumber"></span> de <span class="totalPages"></span></b><br>@include('partials.nome-harmonisys', ['altura' => '11px']): Estética &amp; Saúde</div>
    </div>
</body>
</html>
