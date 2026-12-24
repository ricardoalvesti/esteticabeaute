<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Helvetica Neue", Arial, sans-serif; color: #221f20; font-size: 11px; line-height: 1.45; margin: 0; }
        header { border-bottom: 3px solid #322d30; padding-bottom: 10px; margin-bottom: 14px; display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; }
        .clinica { font-size: 19px; font-weight: 700; color: #322d30; }
        .titulo { text-align: right; }
        .titulo strong { font-size: 14px; }
        .resumo { display: flex; flex-wrap: wrap; gap: 8px 34px; margin-bottom: 14px; }
        .resumo strong { display: block; font-size: 17px; }
        .resumo span, .nota, footer { color: #564e4e; }
        table { border-collapse: collapse; width: 100%; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; }
        th, td { padding: 4px 7px; text-align: left; border-bottom: 1px solid #ddd5d2; vertical-align: top; }
        th { background: #eedcd4; font-size: 10px; }
        .n { text-align: right; white-space: nowrap; }
        .total td { font-weight: 700; border-top: 2px solid #322d30; }
        footer { margin-top: 18px; display: flex; justify-content: space-between; gap: 16px; font-size: 10px; }
    </style>
</head>
<body>
    <header>
        <div class="clinica">{{ $clinica }}</div>
        <div class="titulo"><strong>{{ $titulo }}</strong><br>{{ $periodo }}{{ $filtros === '' ? '' : ' · '.$filtros }}</div>
    </header>

    <div class="resumo">
        @foreach ($dados->resumo as [$rotulo, $valor])
            <div><strong>{{ $valor }}</strong><span>{{ $rotulo }}</span></div>
        @endforeach
    </div>

    @if ($dados->linhas->isEmpty())
        <p>Nada neste período.</p>
    @else
        <table>
            <thead><tr>@foreach ($colunas as $c)<th @class(['n' => $c->tipo->aDireita()])>{{ $c->titulo }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($dados->linhas as $linha)
                    <tr>@foreach ($colunas as $c)<td @class(['n' => $c->tipo->aDireita()])>{{ $c->texto($linha[$c->chave] ?? null) }}</td>@endforeach</tr>
                @endforeach
                {{-- No corpo, e não em tfoot, que se repetiria em toda página. --}}
                @if ($totais)
                    <tr class="total">@foreach ($colunas as $c)<td @class(['n' => $c->tipo->aDireita()])>{{ $loop->first ? 'Total' : $c->texto($totais[$c->chave] ?? null) }}</td>@endforeach</tr>
                @endif
            </tbody>
        </table>
    @endif

    @if ($dados->nota)
        <p class="nota">{{ $dados->nota }}</p>
    @endif

    <footer>
        <span>Gerado em {{ $gerado_em }} por {{ $autor }}</span>
        <span>Documento com dados pessoais. Guarde com cuidado.</span>
    </footer>
</body>
</html>
