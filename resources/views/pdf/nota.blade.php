<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: sans-serif; font-size: 12px; color: #222; }
        .aviso { border: 2px solid #222; padding: 10px; text-align: center; font-size: 18px; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border-bottom: 1px solid #ccc; padding: 5px; text-align: left; }
        td.valor, th.valor { text-align: right; }
    </style>
</head>
<body>
    @if ($nota->conta)
        <div style="margin-bottom:14px">@include('pdf.partials.marca', ['conta' => $nota->conta])</div>
    @endif
    @php($oficial = $nota->canal === 'nacional' && $nota->ambiente === 'producao')
    <div class="aviso">
        @if ($oficial)
            Resumo da NFS-e · não substitui o DANFSe
        @else
            SEM VALOR FISCAL · {{ $nota->canal === 'nacional' ? 'nota do ambiente de testes do governo' : 'nota de teste' }}
        @endif
        {{ $nota->situacao === \App\Domain\Fiscal\SituacaoNota::Cancelada ? ' · CANCELADA' : '' }}
    </div>

    @if ($nota->canal === 'nacional' && $nota->protocolo)
        {{-- O número oficial é o que o governo devolveu; o nosso é o da declaração (DPS). --}}
        <h2>{{ $nota->tipo->getLabel() }} nº {{ $nota->protocolo }}</h2>
        <p>DPS {{ $nota->numero }} · série {{ $nota->serie }}</p>
    @else
        <h2>{{ $nota->tipo->getLabel() }} nº {{ $nota->numero }} · série {{ $nota->serie }}</h2>
    @endif
    <p><strong>{{ $nota->emitente['razao_social'] }}</strong> · CNPJ {{ $nota->emitente['cnpj'] }}</p>
    <p>
        Tomador: {{ $nota->tomador['nome'] }}{{ $nota->tomador['cpf'] ? ' · CPF '.$nota->tomador['cpf'] : ' · sem identificação' }}<br>
        Emissão: {{ \App\Support\Fuso::local($nota->emitida_em)->format('d/m/Y H:i') }}
    </p>
    @if ($nota->descricao)
        <p>{{ $nota->descricao }}</p>
    @endif

    <table>
        <thead><tr><th>Item</th><th>Qtd.</th><th class="valor">Valor</th></tr></thead>
        <tbody>
            @foreach ($nota->itens as $item)
                {{-- Na nota de serviço o nome do procedimento não aparece: vale a descrição acima. --}}
                <tr>
                    <td>{{ $nota->descricao ? 'Serviço '.$item['codigo_servico'] : $item['descricao'] }}</td>
                    <td>{{ $item['quantidade'] }}</td>
                    <td class="valor">{{ \App\Support\Dinheiro::formatar($item['total']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p style="text-align:right;font-size:15px"><strong>Total {{ \App\Support\Dinheiro::formatar(\App\Support\Dinheiro::doBanco($nota->valor)) }}</strong></p>
    <p>Chave: {{ $nota->chave_acesso }}</p>
    @if ($oficial)
        <p>Confira a nota pela chave de acesso em https://www.nfse.gov.br/ConsultaPublica</p>
    @endif
</body>
</html>
