<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Orientação de suplementação</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Helvetica Neue", Arial, sans-serif; color: #26302d; font-size: 13px; line-height: 1.5; margin: 0; }
        header { border-bottom: 3px solid #2a7c71; padding-bottom: 10px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: flex-end; }
        .clinica { font-size: 20px; font-weight: 700; color: #2a7c71; }
        .titulo { font-size: 15px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #c13d5c; }
        .dados { background: #f3f7f6; border-radius: 8px; padding: 10px 14px; margin-bottom: 18px; }
        .rotulo { color: #6b7068; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; }
        h2 { font-size: 13px; margin: 18px 0 6px; color: #2a7c71; text-transform: uppercase; letter-spacing: .05em; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 11px; color: #6b7068; text-transform: uppercase; letter-spacing: .05em; padding: 4px 6px; border-bottom: 2px solid #e4eae8; }
        td { padding: 8px 6px; border-bottom: 1px solid #e4eae8; vertical-align: top; page-break-inside: avoid; }
        td small { display: block; color: #6b7068; }
        .assinatura { margin-top: 60px; text-align: center; }
        .assinatura .linha { width: 280px; border-top: 1px solid #26302d; margin: 0 auto 4px; }
        .aviso { margin-top: 20px; padding: 8px 12px; border-left: 3px solid #c13d5c; background: #fbf1f3; font-size: 12px; }
        footer { margin-top: 24px; font-size: 10px; color: #6b7068; text-align: center; }
    </style>
</head>
<body>
<header>
    <div class="clinica">{{ $clinica->nome }}</div>
    <div class="titulo">Orientação de suplementação</div>
</header>

<div class="dados">
    <div><span class="rotulo">Paciente</span><br><strong>{{ $indicacao->paciente->nome }}</strong>@if($idade = $indicacao->paciente->idadeTexto($indicacao->indicada_em)) · {{ $idade }} @endif</div>
    <div><span class="rotulo">Data</span> {{ $indicacao->indicada_em->format('d/m/Y') }}</div>
    @if($indicacao->sintomas->isNotEmpty())
        <div><span class="rotulo">Queixas consideradas</span><br>{{ $indicacao->sintomas->pluck('nome')->join(', ') }}</div>
    @endif
</div>

<h2>Suplementos indicados</h2>
<table>
    <thead><tr><th>Suplemento</th><th>Posologia</th><th>Duração</th></tr></thead>
    <tbody>
    @forelse($indicacao->itens as $item)
        <tr>
            <td><strong>{{ $item->suplemento->nome }}</strong>
                @if($item->suplemento->apresentacao)<small>{{ $item->suplemento->apresentacao }}</small>@endif
                @if($item->suplemento->orientacoes)<small>{{ $item->suplemento->orientacoes }}</small>@endif
            </td>
            <td>{{ $item->posologia ?: '—' }}</td>
            <td>{{ $item->duracao ?: '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="3">Nenhum suplemento indicado.</td></tr>
    @endforelse
    </tbody>
</table>

@if($indicacao->observacoes)
    <h2>Observações</h2>
    <p>{{ $indicacao->observacoes }}</p>
@endif

<div class="aviso">Siga somente as orientações do seu profissional. Informe alergias e medicamentos em uso e procure a clínica se sentir qualquer desconforto.</div>

<div class="assinatura">
    <div class="linha"></div>
    {{ $indicacao->profissional?->name ?? 'Profissional responsável' }}
    @if ($doc = $indicacao->profissional?->documento())<br>{{ $doc }}@endif
</div>

<footer>Documento gerado pelo E&amp;S · Estética e Saúde em {{ \App\Support\Fuso::agora()->format('d/m/Y H:i') }}.</footer>
</body>
</html>
