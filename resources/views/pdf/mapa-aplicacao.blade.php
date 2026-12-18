@php
    use App\Domain\Aplicacao\RostoAnatomico;

    $f = fn ($n, $c = 2) => \App\Domain\Aplicacao\Diluicao::formatar((float) $n, $c);
    $dil = $mapa->diluicao();
    $foto = $mapa->desenho !== 'vetor';
    $conjunto = $mapa->conjunto_regioes ?: 'padrao';
    $un = $mapa->unidade === 'mL' ? 'mL' : 'U';
    // Só as regiões onde houve aplicação.
    $tabela = array_filter(RostoAnatomico::tabela($mapa->pontos, $mapa->rastreio['instr'] ?? [], $conjunto), fn ($l) => $l['d'] + $l['e'] + $l['c'] > 0);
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
        .faces { display: flex; gap: 8px; justify-content: space-between; }
        .face-cx { width: 32%; text-align: center; }
        .face { width: 100%; }
        .rosto-foto { width: 215px; margin: 0 auto 4px; }
        .compacto header { margin-bottom: 10px; }
        .compacto .dados { margin-bottom: 8px; padding: 6px 12px; }
        .compacto .assinatura { margin-top: 28px; }
        .compacto footer { margin-top: 8px; }
        table.anatomica { width: 100%; font-size: 11px; margin-top: 6px; }
        table.anatomica th, table.anatomica td { border: 1px solid #d5dad3; padding: 2px 6px; }
        table.anatomica th { background: #e3f0ed; }
        .cores { font-size: 11px; margin: 4px 0; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .face-rot { font-weight: 700; font-size: 12px; }
        table.reg { width: 100%; margin-top: 10px; font-size: 11px; }
        table.reg td { padding: 2px 6px; }
        tr.vz td { color: #9aa3a0; }
        .etiquetas { display: flex; gap: 8px; }
        .etq { border: 1px dashed #9aa3a0; border-radius: 6px; padding: 6px 10px; width: 32%; font-size: 11px; }
    </style>
</head>
<body @class(['compacto' => $mapa->desenho !== 'vetor'])>
<header>
    <div class="clinica">{{ $clinica->nome }}</div>
    <div class="titulo">Mapa de aplicação</div>
</header>

<div class="dados">
    <div><span class="rotulo">Paciente</span><br><strong>{{ $mapa->paciente->nome }}</strong>@if ($idade = $mapa->paciente->idadeTexto($mapa->aplicada_em)) · {{ $idade }} @endif</div>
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

@if ($foto)
    <div class="rosto-foto">{!! RostoAnatomico::svgDoMapa($mapa, $mapa->unidade) !!}</div>
    @if ($mapa->unidade !== 'frasco')
        @include('pdf.partials.tabela-anatomica', ['mapa' => $mapa, 'unidade' => $un])
    @endif
@else
<div class="faces">
    @foreach(RostoAnatomico::VISTAS as $v => $rotulo)
        <div class="face-cx">{!! RostoAnatomico::svgCompleto($v, $mapa->sexo ?? 'f', false, $mapa->pontos, true, $conjunto, $mapa->unidade !== 'frasco') !!}<div class="face-rot">{{ $rotulo }}</div></div>
    @endforeach
</div>

<table class="reg">
    <thead><tr><th>#</th><th>Região</th><th>D ({{ $un }})</th><th>E ({{ $un }})</th><th>Agulha / Cânula</th></tr></thead>
    <tbody>
    @foreach($tabela as $n => $l)
        <tr @class(['vz' => $l['d'] + $l['e'] == 0])><td>{{ $n }}</td><td>{{ $l['nome'] }}</td><td>{{ $l['d'] ? $f($l['d'], 2) : '' }}</td><td>{{ $l['e'] ? $f($l['e'], 2) : '' }}</td><td>{{ $l['instr'] === 'A' ? 'Agulha' : ($l['instr'] === 'C' ? 'Cânula' : '') }}</td></tr>
    @endforeach
    </tbody>
</table>
@endif
{{-- Na foto a soma já está no fim da tabela. --}}
@if (! $foto || $mapa->unidade === 'frasco')
    <div class="total">Total: {{ $mapa->totalFormatado() }}</div>
@endif
@if($dil && $mapa->total_unidades > 0)
    <div style="font-size:12px;color:#6b7068">Volume total: {{ $f($dil->volumeMl($mapa->total_unidades), 3) }} mL</div>
@endif

@php($etiquetas = collect($mapa->rastreio['etiquetas'] ?? [])->filter(fn ($e) => ($e['produto'] ?? '') !== '' || ($e['lote'] ?? '') !== ''))
@if($etiquetas->isNotEmpty() && $mapa->usaRastreio())
    <h2>Rastreio do produto</h2>
    <div class="etiquetas">
        @foreach($etiquetas as $e)
            <div class="etq"><strong>{{ $e['produto'] ?: '—' }}</strong><br>Lote: {{ $e['lote'] ?: '—' }} · Val.: {{ $e['validade'] ?: '—' }}</div>
        @endforeach
    </div>
@endif

@if($mapa->observacoes)
    <h2>Observações</h2>
    <p>{{ $mapa->observacoes }}</p>
@endif

<div class="assinatura">
    <div class="linha"></div>
    <div>{{ $mapa->profissional?->name ?? 'Profissional responsável' }}</div>
    @if ($doc = $mapa->profissional?->documento())<div>{{ $doc }}</div>@endif
</div>
@include('pdf.partials.fotos-procedimento', ['mapas' => [$mapa]])
<footer>Registro de apoio. Lado D = direito do paciente, E = esquerdo. Imagem ilustrativa, sem escala. Gerado pelo E&amp;S — Estética e Saúde.</footer>
</body>
</html>
