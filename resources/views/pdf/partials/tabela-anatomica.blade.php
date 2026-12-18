{{-- Tabela anatômica dos PDFs. Recebe $mapa (ou null, para preencher no papel) e $unidade. --}}
@php
    use App\Domain\Aplicacao\Diluicao;
    use App\Domain\Aplicacao\RostoAnatomico;

    $emMl = $unidade === 'mL';
    $rastreio = $mapa?->rastreio ?? [];
    $linhas = RostoAnatomico::tabela($mapa?->pontos ?? [], $rastreio['instr'] ?? [], 'foto');
    $livres = $rastreio['extras'] ?? [[], []];
    // Com mapa preenchido, só entram as regiões onde houve aplicação; sem mapa, a folha sai completa para o papel.
    if ($mapa) {
        $linhas = array_filter($linhas, fn ($l) => RostoAnatomico::quantidade($l) !== '');
        $livres = array_values(array_filter($livres, fn ($e) => filled($e['nome'] ?? null) || ($e['qtd'] ?? 0) > 0));
    }
    $indicesLivres = $mapa ? array_keys($livres) : [0, 1];
@endphp
<table class="anatomica">
    <tr>
        <th style="width:24%">Região anatômica</th>
        <th>Produto</th>
        <th>Quantidade<br>(dir. / esq.)</th>
        @if ($emMl)<th>Plano de aplicação</th>@endif
        <th>Agulha (A)<br>Cânula (C)</th>
    </tr>
    @foreach ($linhas as $n => $l)
        @php $qtd = RostoAnatomico::quantidade($l); @endphp
        <tr>
            <td>{{ $l['nome'] }}</td>
            <td>{{ $rastreio['produtos'][$n] ?? ($qtd !== '' ? $mapa?->produto : '') }}</td>
            <td style="text-align:center">{{ $qtd }}</td>
            @if ($emMl)<td>{{ $rastreio['plano'][$n] ?? '' }}</td>@endif
            <td style="text-align:center">{{ $l['instr'] }}</td>
        </tr>
    @endforeach
    @foreach ($indicesLivres as $i)
        @php $e = $livres[$i] ?? []; @endphp
        <tr style="height:20px">
            <td>{{ $e['nome'] ?? '' }}</td>
            <td>{{ $e['produto'] ?? '' }}</td>
            <td style="text-align:center">{{ ($e['qtd'] ?? 0) > 0 ? Diluicao::formatar((float) $e['qtd']) : '' }}</td>
            @if ($emMl)<td>{{ $e['plano'] ?? '' }}</td>@endif
            <td style="text-align:center">{{ $e['instr'] ?? '' }}</td>
        </tr>
    @endforeach
    <tr>
        <th colspan="2">{{ $emMl ? 'Volume total (mL)' : 'Total de unidades' }}</th>
        <th style="text-align:center">{{ $mapa?->totalFormatado() }}</th>
        <th @if ($emMl) colspan="2" @endif></th>
    </tr>
</table>
@if ($unidade === 'U')
    <p class="cores">
        @foreach (RostoAnatomico::coresUnidades() as $u => $cor)
            <span style="color:{{ $cor }}">●</span> {{ $u }} U &nbsp;
        @endforeach
        <span style="color:{{ RostoAnatomico::COR_OUTRO }}">●</span> outro valor
    </p>
@endif
