<?php

namespace App\Domain\Fiscal;

use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\TipoItem;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal;
use App\Rules\CnpjValido;

/** O que falta para a nota sair, em português, com o lugar onde se resolve. */
class PendenciasFiscais
{
    /** @return list<array{texto: string, onde: string, id: ?int}> */
    public static function da(Venda $venda, TipoNota $tipo): array
    {
        $config = ConfiguracaoFiscal::atual();
        $faltas = [];

        $empresa = ['razao_social' => 'razão social', 'cnpj' => 'CNPJ', 'regime' => 'regime tributário', 'logradouro' => 'rua',
            'numero' => 'número', 'bairro' => 'bairro', 'municipio' => 'cidade', 'uf' => 'UF', 'codigo_ibge' => 'código IBGE']
            + ($tipo === TipoNota::Nfse ? ['inscricao_municipal' => 'inscrição municipal'] : ['inscricao_estadual' => 'inscrição estadual']);
        $vazios = array_values(array_filter($empresa, fn (string $rotulo, string $campo) => blank($config->{$campo}), ARRAY_FILTER_USE_BOTH));

        if (filled($config->cnpj) && ! CnpjValido::valido($config->cnpj)) {
            $vazios[] = 'um CNPJ válido';
        }

        if ($vazios !== []) {
            $faltas[] = ['texto' => 'Na configuração fiscal, falta: '.implode(', ', $vazios).'.', 'onde' => 'configuracao', 'id' => null];
        }

        $obrigatorios = $tipo === TipoNota::Nfse
            ? ['codigo_servico' => 'código de serviço']
            : ['ncm' => 'NCM', 'cfop' => 'CFOP', 'csosn' => 'CSOSN ou CST', 'origem' => 'origem'];

        $valores = MontaNota::valores($venda, $tipo);

        // Item de valor zero não entra na nota, então não precisa de código.
        foreach (MontaNota::itensDe($venda, $tipo)->filter(fn ($i) => $valores[$i->id] > 0) as $item) {
            $cadastros = MontaNota::cadastros($item);

            if ($cadastros->isEmpty()) {
                $faltas[] = ['texto' => "O cadastro de \"{$item->descricao}\" não existe mais.", 'onde' => 'nenhum', 'id' => null];
            }

            foreach ($cadastros as $cadastro) {
                $falta = array_filter($obrigatorios, fn (string $rotulo, string $campo) => blank($cadastro->{$campo}), ARRAY_FILTER_USE_BOTH);

                if ($tipo === TipoNota::Nfse && blank($cadastro->aliquota_iss) && blank($config->aliquota_iss)) {
                    $falta[] = 'alíquota de ISS';
                }

                if ($falta !== []) {
                    $onde = $item->tipo === TipoItem::Pacote ? TipoItem::Procedimento : $item->tipo;
                    $faltas[] = ['texto' => "Em \"{$onde->descricaoDe($cadastro)}\", falta: ".implode(', ', $falta).'.', 'onde' => $onde->value, 'id' => $cadastro->getKey()];
                }
            }
        }

        return array_values(array_unique($faltas, SORT_REGULAR));
    }
}
