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
    <div class="aviso">SEM VALOR FISCAL · nota de teste{{ $nota->situacao === \App\Domain\Fiscal\SituacaoNota::Cancelada ? ' · CANCELADA' : '' }}</div>

    <h2>{{ $nota->tipo->getLabel() }} nº {{ $nota->numero }} · série {{ $nota->serie }}</h2>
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
</body>
</html>
