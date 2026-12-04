<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Solicitação de exames</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Helvetica Neue", Arial, sans-serif; color: #26302d; font-size: 13px; line-height: 1.5; margin: 0; }
        header { border-bottom: 3px solid #2a7c71; padding-bottom: 10px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: flex-end; }
        .clinica { font-size: 20px; font-weight: 700; color: #2a7c71; }
        .titulo { font-size: 15px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #c13d5c; }
        .dados { background: #f3f7f6; border-radius: 8px; padding: 10px 14px; margin-bottom: 18px; }
        .dados div { margin: 2px 0; }
        .rotulo { color: #6b7068; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; }
        h2 { font-size: 13px; margin: 18px 0 6px; color: #2a7c71; text-transform: uppercase; letter-spacing: .05em; }
        ul { list-style: none; padding: 0; margin: 0; }
        li { padding: 6px 0; border-bottom: 1px solid #e4eae8; page-break-inside: avoid; }
        li small { display: block; color: #6b7068; }
        .caixa { display: inline-block; width: 11px; height: 11px; border: 1.5px solid #2a7c71; border-radius: 3px; margin-right: 8px; vertical-align: -1px; }
        .assinatura { margin-top: 60px; text-align: center; }
        .assinatura .linha { width: 280px; border-top: 1px solid #26302d; margin: 0 auto 4px; }
        footer { margin-top: 30px; font-size: 10px; color: #6b7068; text-align: center; }
    </style>
</head>
<body>
<header>
    <div class="clinica">{{ $clinica->nome }}</div>
    <div class="titulo">Solicitação de exames</div>
</header>

<div class="dados">
    <div><span class="rotulo">Paciente</span><br><strong>{{ $solicitacao->paciente->nome }}</strong>@if($idade = $solicitacao->paciente->idadeTexto($solicitacao->solicitada_em)) · {{ $idade }} @endif</div>
    <div><span class="rotulo">Data</span> {{ $solicitacao->solicitada_em->format('d/m/Y') }}</div>
    @if($solicitacao->indicacao)
        <div><span class="rotulo">Indicação clínica</span><br>{{ $solicitacao->indicacao }}</div>
    @endif
</div>

@php($grupos = $solicitacao->exames->groupBy(fn ($e) => $e->categoria ?: 'Outros'))
@foreach($grupos as $categoria => $exames)
    <h2>{{ $categoria }}</h2>
    <ul>
        @foreach($exames as $exame)
            <li><span class="caixa"></span><strong>{{ $exame->nome }}</strong>@if($exame->preparo)<small>Preparo: {{ $exame->preparo }}</small>@endif</li>
        @endforeach
    </ul>
@endforeach

@if($solicitacao->observacoes)
    <h2>Observações</h2>
    <p>{{ $solicitacao->observacoes }}</p>
@endif

<div class="assinatura">
    <div class="linha"></div>
    {{ $solicitacao->profissional?->name ?? 'Profissional responsável' }}
    @if ($doc = $solicitacao->profissional?->documento())<br>{{ $doc }}@endif
</div>

<footer>Documento gerado pelo E&amp;S · Estética e Saúde em {{ \App\Support\Fuso::agora()->format('d/m/Y H:i') }}. Leve este documento ao laboratório e, depois, traga ou envie o resultado para a clínica.</footer>
</body>
</html>
