@php
    use App\Domain\Aplicacao\Diluicao;
    use App\Domain\Aplicacao\RostoAnatomico;
    use App\Domain\Fichas\StatusFicha;
    use App\Domain\Fichas\TermoRenderizado;
    use App\Domain\Fichas\TipoPlano;
    use Illuminate\Support\Facades\Storage;

    $paciente = $ficha->paciente;
    $textos = TermoRenderizado::de($ficha);
    $copia = $ficha->copia_modelo;
    $tipo = $ficha->tipoPlano();
    $conjunto = $copia['conjunto_regioes'] ?? 'padrao';
    $mapas = $ficha->mapas()->orderBy('sessao')->orderBy('id')->get();
    $f = fn ($n, $c = 2) => Diluicao::formatar((float) $n, $c);

    $imagem = function (?string $caminho, string $mime = 'image/png') {
        return $caminho && Storage::disk('docs')->exists($caminho)
            ? 'data:'.$mime.';base64,'.base64_encode(Storage::disk('docs')->get($caminho))
            : null;
    };

    $assinada = $ficha->assinada_em !== null;
    $faixa = match (true) {
        $ficha->trashed() => 'FICHA EXCLUÍDA',
        default => match ($ficha->status) {
        StatusFicha::Revogada => 'CONSENTIMENTO REVOGADO',
        StatusFicha::Substituida => 'FICHA SUBSTITUÍDA POR UMA NOVA VERSÃO',
        default => null,
        },
    };
    $marca = fn (bool $sim) => $sim ? '☑' : '☐';
    $produto = $ficha->produto_informado ?? [];
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Ficha de anamnese</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Helvetica Neue", Arial, sans-serif; color: #221f20; font-size: 12px; line-height: 1.5; margin: 0; }
        header { border-bottom: 3px solid #322d30; padding-bottom: 10px; margin-bottom: 14px; display: flex; justify-content: space-between; align-items: flex-end; }
        .clinica { font-size: 20px; font-weight: 700; color: #322d30; }
        .titulo { font-size: 14px; font-weight: 700; text-align: right; }
        .nova-pagina { break-before: page; page-break-before: always; }
        /* Declaração, fotos e revogação ficam na última página; a revogação vai para o pé dela (A4 útil = ~1008px). */
        .ultima { break-before: page; display: flex; flex-direction: column; min-height: 985px; }
        .ultima .revogacao { margin-top: auto; }
        h2 { font-size: 13px; margin: 16px 0 6px; color: #322d30; text-transform: uppercase; letter-spacing: .05em; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #ddd5d2; padding: 4px 8px; text-align: left; vertical-align: top; }
        th { background: #eedcd4; font-size: 11px; }
        tr { break-inside: avoid; }
        .faixa { background: #8c4a33; color: #fff; font-weight: 700; text-align: center; padding: 6px; border-radius: 6px; margin-bottom: 10px; }
        .alerta { border: 1px solid #8c4a33; border-radius: 8px; padding: 8px 12px; margin: 10px 0; }
        .texto { white-space: pre-line; text-align: justify; }
        .faces { display: flex; gap: 8px; justify-content: space-between; margin-top: 8px; break-inside: avoid; }
        .face-cx { width: 32%; text-align: center; }
        .face { width: 100%; max-height: 230px; }
        .rostos-foto { display: flex; justify-content: center; gap: 16px; margin: 6px 0; break-inside: avoid; }
        .rostos-foto div { width: 210px; }
        .rostos-foto .face { max-height: none; }
        table.anatomica { font-size: 10.5px; }
        table.anatomica th, table.anatomica td { padding: 1.5px 6px; }
        .cores { font-size: 10.5px; margin: 4px 0; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .assinaturas { display: flex; gap: 30px; margin-top: 18px; break-inside: avoid; }
        .assinatura { flex: 1; text-align: center; }
        .assinatura .quadro { height: 70px; display: flex; align-items: flex-end; justify-content: center; border-bottom: 1px solid #221f20; margin-bottom: 4px; }
        .assinatura img { max-height: 68px; max-width: 100%; }
        .caixa { border: 1px solid #ddd5d2; border-radius: 8px; padding: 8px 12px; margin-top: 14px; break-inside: avoid; }
        .etiquetas { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
        .etq { border: 1px dashed #9d9190; border-radius: 6px; padding: 6px; width: 23%; min-height: 60px; font-size: 10px; break-inside: avoid; }
        .etq img { max-width: 100%; }
        footer { margin-top: 18px; font-size: 9.5px; color: #625a5a; text-align: center; word-break: break-all; }
    </style>
</head>
<body>
<header>
    <div class="clinica">{{ $ficha->conta->nome }}</div>
    <div class="titulo">Ficha de anamnese · {{ $ficha->nome() }}<br><span style="font-weight:400">{{ \App\Support\Fuso::local($ficha->created_at)->format('d/m/Y') }} · {{ $ficha->status->getLabel() }}</span></div>
</header>

@if ($faixa)<div class="faixa">{{ $faixa }}</div>@endif

<div><strong>Paciente:</strong> {{ $paciente->nome }}@if ($idade = $paciente->idadeTexto(\App\Support\Fuso::local($ficha->assinada_em))) · {{ $idade }} @endif @if ($paciente->telefone) · {{ $paciente->telefone }} @endif</div>

@if (! empty($ficha->alertas))
    <div class="alerta"><strong>Atenção:</strong> {{ implode(' · ', $ficha->alertas) }}</div>
@endif

<h2>Anamnese</h2>
<table>
    @foreach ($copia['perguntas'] as $p)
        @php $r = $ficha->respostas[$p['id']] ?? null; @endphp
        <tr>
            <td style="width:60%">{{ $p['texto'] }}</td>
            <td>
                @if ($p['tipo'] === 'sim_nao')
                    @if ($r)
                        {{ ['sim' => 'Sim', 'nao' => 'Não', 'nao_sei' => 'Não sei'][$r['v']] ?? '' }}{{ filled($r['detalhe'] ?? null) ? ' — '.$r['detalhe'] : '' }}
                    @else
                        (&nbsp;&nbsp;&nbsp;) Sim &nbsp; (&nbsp;&nbsp;&nbsp;) Não
                    @endif
                @else
                    {{ $r['v'] ?? '' }}
                @endif
            </td>
        </tr>
    @endforeach
</table>

@if ($tipo !== TipoPlano::Nenhum)
    <h2 class="nova-pagina">Plano de tratamento</h2>

    @if ($tipo === TipoPlano::Sessoes)
        @if ($ficha->opcao)<p><strong>Substância:</strong> {{ $ficha->opcao }}</p>@endif
        @php $porSessao = $mapas->keyBy('sessao'); @endphp
        <table>
            <tr><th>Sessão</th><th>Data</th><th>Região tratada</th><th>Frascos / seringas</th><th>Produto</th><th>Lote · validade</th></tr>
            @foreach (range(1, max((int) ($copia['sessoes_padrao'] ?? 3), (int) $porSessao->keys()->max(), 1)) as $n)
                @php $m = $porSessao->get($n); @endphp
                <tr style="height:26px">
                    <td>{{ $n }}ª sessão</td>
                    <td>{{ $m?->aplicada_em->format('d/m/Y') }}</td>
                    <td>{{ $m?->rastreio['sessao']['regiao'] ?? '' }}</td>
                    <td>{{ $m?->totalFormatado() }}</td>
                    <td>{{ $m?->produto }}</td>
                    <td>{{ $m ? trim(($m->lote ?: '—').' · '.($m->validade?->format('m/Y') ?? '—')) : '' }}</td>
                </tr>
            @endforeach
        </table>
        @foreach ($mapas->filter(fn ($m) => $ficha->usaMapa() && ! empty($m->pontos)) as $m)
            <p><strong>{{ $m->sessao }}ª sessão</strong></p>
            @if ($m->desenho !== 'vetor')
                <div class="rostos-foto"><div>{!! RostoAnatomico::svgDoMapa($m, 'frasco') !!}</div></div>
            @else
                <div class="faces">
                    @foreach (RostoAnatomico::VISTAS as $v => $rotulo)
                        <div class="face-cx">{!! RostoAnatomico::svgCompleto($v, $m->sexo ?? 'f', false, $m->pontos, true, $m->conjunto_regioes, false) !!}<div>{{ $rotulo }}</div></div>
                    @endforeach
                </div>
            @endif
        @endforeach
    @else
        @php
            $m = $mapas->first();
            $un = $tipo === TipoPlano::Volume ? 'mL' : 'U';
            $foto = ! $m || $m->desenho !== 'vetor';
            $conjunto = $m?->conjunto_regioes ?? $conjunto;
            $linhas = RostoAnatomico::tabela($m?->pontos ?? [], $m?->rastreio['instr'] ?? [], $conjunto);
            if ($m) {
                $linhas = array_filter($linhas, fn ($l) => $l['d'] + $l['e'] > 0);
            }
        @endphp
        @if (! $ficha->usaMapa())
            {{-- Sem mapa: nem rosto nem tabela por região. --}}
        @elseif ($foto)
            <div class="rostos-foto">
                @if ($m)
                    <div>{!! RostoAnatomico::svgDoMapa($m, $un) !!}</div>
                @else
                    {{-- Em branco, para marcar no papel: o rosto do sexo informado, ou os dois. --}}
                    @foreach ($paciente->sexo ? [$paciente->sexo] : ['f', 'm'] as $s)
                        <div>{!! RostoAnatomico::svgFoto($s, [], $un) !!}</div>
                    @endforeach
                @endif
            </div>
            @include('pdf.partials.tabela-anatomica', ['mapa' => $m, 'unidade' => $un])
        @else
        <table>
            <tr>
                <th>Região</th>
                @if ($tipo === TipoPlano::Volume)<th>Volume aplicado</th><th>Plano de aplicação</th><th>Agulha / Cânula</th>@else<th>Unidades (U)</th>@endif
            </tr>
            @foreach ($linhas as $n => $l)
                <tr>
                    <td>{{ $l['nome'] }}</td>
                    <td>{{ $l['d'] + $l['e'] > 0 ? $f($l['d'] + $l['e']).' '.$un : '' }}</td>
                    @if ($tipo === TipoPlano::Volume)
                        <td>{{ $m?->rastreio['plano'][$n] ?? '' }}</td>
                        <td>{{ ['A' => 'Agulha', 'C' => 'Cânula'][$l['instr']] ?? '' }}</td>
                    @endif
                </tr>
            @endforeach
            <tr><th>Total</th><th @if ($tipo === TipoPlano::Volume) colspan="3" @endif>{{ $m?->totalFormatado() }}</th></tr>
        </table>
        @endif
        <p>
            <strong>Produto:</strong> {{ $m?->produto ?: '________________' }} ·
            <strong>Data de aplicação:</strong> {{ $m?->aplicada_em->format('d/m/Y') ?? '___/___/_____' }} ·
            <strong>Validade:</strong> {{ $m?->validade?->format('d/m/Y') ?? '___/___/_____' }} ·
            <strong>Nº do lote:</strong> {{ $m?->lote ?: '____________' }}
            @if ($tipo === TipoPlano::Unidades) · <strong>Volume de reconstituição:</strong> {{ $m?->diluente_ml ? $f($m->diluente_ml).' mL' : '________' }} @endif
        </p>
        @if ($ficha->usaMapa() && ! $foto && $m && ! empty($m->pontos))
            <div class="faces">
                @foreach (RostoAnatomico::VISTAS as $v => $rotulo)
                    <div class="face-cx">{!! RostoAnatomico::svgCompleto($v, $m->sexo ?? 'f', false, $m->pontos, true, $conjunto) !!}<div>{{ $rotulo }}</div></div>
                @endforeach
            </div>
        @endif
        @php
            // Fichas anteriores à opção continuam como antes: quadros em branco só em mL.
            $temEtiqueta = $m && (! empty($m->fotos_etiquetas) || collect($m->rastreio['etiquetas'] ?? [])->contains(fn ($e) => ($e['produto'] ?? '') !== '' || ($e['lote'] ?? '') !== ''));
            $pedeRastreio = $m ? $m->usaRastreio($copia) : (bool) ($copia['usa_rastreio'] ?? true);
        @endphp
        @if ($pedeRastreio && ($tipo === TipoPlano::Volume || $temEtiqueta || ($m?->rastreio['mostrar'] ?? $copia['usa_rastreio'] ?? false)))
            <div class="etiquetas">
                @foreach (range(1, 4) as $n)
                    @php $e = $m?->rastreio['etiquetas'][$n - 1] ?? null; @endphp
                    @php $foto = $imagem($m?->fotos_etiquetas[$n] ?? null, 'image/jpeg'); @endphp
                    <div class="etq">
                        @if ($foto)<img src="{{ $foto }}" alt="Etiqueta {{ $n }}">@endif
                        @if ($e && (($e['produto'] ?? '') !== '' || ($e['lote'] ?? '') !== ''))
                            <div><strong>{{ $e['produto'] ?: '—' }}</strong><br>Lote: {{ $e['lote'] ?: '—' }} · Val.: {{ $e['validade'] ?: '—' }}</div>
                        @elseif (! $foto)
                            Cole aqui a etiqueta
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    @endif

    @foreach ($mapas->filter(fn ($m) => filled($m->observacoes)) as $m)
        <p><strong>Observações{{ $m->sessao ? " ({$m->sessao}ª sessão)" : '' }}:</strong> {{ $m->observacoes }}</p>
    @endforeach
@endif

<h2 class="nova-pagina">Termo de consentimento</h2>
<div class="texto">{{ $textos['paciente'] }}</div>
@if ($textos['produto'])
    <p>{{ $textos['produto'] }}<br><strong>Produto:</strong> {{ $produto['nome'] ?? '—' }} · <strong>Lote:</strong> {{ $produto['lote'] ?? '—' }} · <strong>Validade:</strong> {{ $produto['validade'] ?? '—' }}</p>
@endif

<p>
    {{ $marca($assinada) }} Li, entendi e autorizo o procedimento. Não escondi informações sobre minha saúde.<br>
    {{ $marca($assinada) }} Estou ciente das orientações e cuidados antes e depois.
</p>
@if ($textos['imagem'])
    <p>
        @if ($assinada)
            <strong>Uso de imagem (opcional): {{ ($ficha->aceites['imagem'] ?? false) ? 'autorizado' : 'não autorizado' }}.</strong>
        @else
            ☐ <strong>Opcional:</strong>
        @endif
        {{ $textos['imagem'] }}
    </p>
@endif

<div class="assinaturas">
    <div class="assinatura">
        <div class="quadro">@if ($img = $imagem($ficha->assinatura_paciente_path))<img src="{{ $img }}" alt="Assinatura do paciente">@endif</div>
        <div>Assinatura do paciente<br>{{ $paciente->nome }}@if ($assinada)<br>{{ \App\Support\Fuso::local($ficha->assinada_em)->format('d/m/Y H:i') }}@endif</div>
    </div>
</div>

<div class="ultima">
<h2 style="margin-top:0">Declaração do profissional de saúde</h2>
<div class="texto">{{ $textos['profissional'] }}</div>
<div class="assinaturas">
    <div class="assinatura">
        <div class="quadro">@if ($img = $imagem($ficha->assinatura_profissional_path))<img src="{{ $img }}" alt="Assinatura do profissional">@endif</div>
        <div>Profissional de saúde{{ $ficha->finalizada_em ? ': '.($ficha->profissional_nome ?? $ficha->profissional?->name) : '' }}<br>
            Conselho e nº de inscrição: {{ $ficha->documentoProfissional() ?? '______________' }}
            @if ($ficha->finalizada_em)<br>{{ \App\Support\Fuso::local($ficha->finalizada_em)->format('d/m/Y H:i') }}@endif</div>
    </div>
</div>

@include('pdf.partials.fotos-procedimento', ['mapas' => $mapas])

@if ($ficha->temRevogacao())
<div class="caixa revogacao">
    <strong>Revogação do consentimento</strong>
    <div class="texto">{{ $textos['revogacao'] }}</div>
    @if ($ficha->revogada_em)
        <p><strong>Revogado em {{ \App\Support\Fuso::local($ficha->revogada_em)->format('d/m/Y H:i') }}.</strong> {{ $ficha->revogacao_motivo }}</p>
        @if ($img = $imagem($ficha->revogacao_assinatura_path))<img src="{{ $img }}" alt="Assinatura da revogação" style="max-height:60px">@endif
    @else
        <p>Data: ___/___/_____ &nbsp;&nbsp; Assinatura do paciente: ________________________________</p>
    @endif
</div>
@endif

<footer>
    @if ($assinada)
        Assinado eletronicamente na tela (assinatura eletrônica simples){{ $ficha->assinada_conduzida_nome ? ', conduzido por '.$ficha->assinada_conduzida_nome : '' }}. Código de verificação: {{ $ficha->hash }}
    @else
        Documento ainda não assinado no sistema.
    @endif
    <br>Gerado pelo E&amp;S — Estética e Saúde.
</footer>
</div>
</body>
</html>
