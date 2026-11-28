@php
    $f = fn ($n, $c = 2) => \App\Domain\Aplicacao\Diluicao::formatar((float) $n, $c);
    $dil = $mapa->diluicao();
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Mapa de aplicação</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Helvetica Neue", Arial, sans-serif; color: #26302d; font-size: 13px; line-height: 1.5; margin: 0; }
        header { border-bottom: 3px solid #2a7c71; padding-bottom: 10px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: flex-end; }
        .clinica { font-size: 20px; font-weight: 700; color: #2a7c71; }
        .titulo { font-size: 15px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #c13d5c; }
        .dados { background: #f3f7f6; border-radius: 8px; padding: 10px 14px; margin-bottom: 14px; }
        .dados div { margin-bottom: 2px; }
        .rotulo { color: #6b7068; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; }
        h2 { font-size: 13px; margin: 16px 0 6px; color: #2a7c71; text-transform: uppercase; letter-spacing: .05em; }
        .corpo { display: flex; gap: 24px; align-items: flex-start; }
        .rosto { width: 300px; color: #4a5551; }
        table { border-collapse: collapse; min-width: 240px; }
        th { text-align: left; font-size: 11px; color: #6b7068; text-transform: uppercase; letter-spacing: .05em; padding: 4px 6px; border-bottom: 2px solid #e4eae8; }
        td { padding: 4px 6px; border-bottom: 1px solid #e4eae8; }
        .total { font-size: 16px; font-weight: 700; color: #2a7c71; margin-top: 8px; }
        .assinatura { margin-top: 50px; text-align: center; }
        .assinatura .linha { width: 280px; border-top: 1px solid #26302d; margin: 0 auto 4px; }
        footer { margin-top: 20px; font-size: 10px; color: #6b7068; text-align: center; }
    </style>
</head>
<body>
<header>
    <div class="clinica">{{ $clinica->nome }}</div>
    <div class="titulo">Mapa de aplicação</div>
</header>

<div class="dados">
    <div><span class="rotulo">Paciente</span><br><strong>{{ $mapa->paciente->nome }}</strong></div>
    <div><span class="rotulo">Data</span> {{ $mapa->aplicada_em->format('d/m/Y') }}
        @if($mapa->profissional) · <span class="rotulo">Profissional</span> {{ $mapa->profissional->name }} @endif</div>
    @if($mapa->produto || $mapa->lote || $mapa->validade)
        <div><span class="rotulo">Produto</span> {{ $mapa->produto ?: '—' }}
            @if($mapa->lote) · <span class="rotulo">Lote</span> {{ $mapa->lote }} @endif
            @if($mapa->validade) · <span class="rotulo">Validade</span> {{ $mapa->validade->format('d/m/Y') }} @endif</div>
    @endif
    @if($dil)
        <div><span class="rotulo">Diluição</span> {{ $f($dil->frascoUnidades) }} U em {{ $f($dil->diluenteMl) }} mL
            = {{ $f($dil->concentracao()) }} U/mL</div>
    @endif
</div>

<div class="corpo">
    <svg class="rosto" viewBox="0 0 100 120" xmlns="http://www.w3.org/2000/svg">
        @include('partials.rosto-base')
        @foreach($mapa->pontos as $p)
            <circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="4" fill="#14b8a6" stroke="white" stroke-width="0.8" />
            <text x="{{ $p['x'] }}" y="{{ $p['y'] + 1.4 }}" text-anchor="middle" font-size="3.6" font-weight="700" fill="white">{{ $f($p['u'], 1) }}</text>
        @endforeach
    </svg>

    <div>
        <table>
            <thead><tr><th>#</th><th>Região</th><th>Unidades</th></tr></thead>
            <tbody>
            @forelse($mapa->pontos as $i => $p)
                <tr><td>{{ $i + 1 }}</td><td>{{ $p['nome'] ?: '—' }}</td><td>{{ $f($p['u']) }} U</td></tr>
            @empty
                <tr><td colspan="3">Nenhum ponto marcado.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="total">Total: {{ $f($mapa->total_unidades) }} U
            @if($dil && $mapa->total_unidades > 0)
                <div style="font-size:12px;font-weight:400;color:#6b7068">Volume total: {{ $f($dil->volumeMl($mapa->total_unidades), 3) }} mL</div>
            @endif
        </div>
    </div>
</div>

@if($mapa->observacoes)
    <h2>Observações</h2>
    <p>{{ $mapa->observacoes }}</p>
@endif

<div class="assinatura">
    <div class="linha"></div>
    <div>{{ $mapa->profissional?->name ?? 'Profissional responsável' }}</div>
</div>

<footer>Registro de apoio. Lado D = direito do paciente. Gerado pelo E&amp;S — Estética e Saúde.</footer>
</body>
</html>
