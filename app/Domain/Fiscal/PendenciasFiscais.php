<?php

namespace App\Domain\Fiscal;

use App\Domain\Cofre\Models\Credencial;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\TipoItem;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal;
use App\Rules\CnpjValido;
use App\Support\Fuso;
use Illuminate\Database\Eloquent\Model;

/** O que falta para a nota sair, em português, com o lugar onde se resolve. */
class PendenciasFiscais
{
    /** @return list<array{texto: string, onde: string, id: ?int}> */
    public static function da(Venda $venda, TipoNota $tipo, ?array $ids = null): array
    {
        $config = ConfiguracaoFiscal::atual();
        $faltas = [];

        $empresa = ['razao_social' => 'razão social', 'cnpj' => 'CNPJ', 'regime' => 'regime tributário', 'logradouro' => 'rua',
            'numero' => 'número', 'bairro' => 'bairro', 'municipio' => 'cidade', 'uf' => 'UF', 'codigo_ibge' => 'código IBGE']
            + ($tipo === TipoNota::Nfce ? ['inscricao_estadual' => 'inscrição estadual']
                // No Emissor Nacional a inscrição só vai se o município tiver o cadastro de contribuintes.
                : ($config->canal_nfse === 'nacional' ? [] : ['inscricao_municipal' => 'inscrição municipal']));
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

        $nacional = $tipo === TipoNota::Nfse && $config->canal_nfse === 'nacional';

        if ($nacional) {
            array_push($faltas, ...self::doEmissorNacional($config));
        }

        $valores = MontaNota::valores($venda, $tipo);

        // Item de valor zero não entra na nota, então não precisa de código.
        foreach (MontaNota::itensDe($venda, $tipo)->filter(fn ($i) => $valores[$i->id] > 0 && ($ids === null || in_array($i->id, $ids, true))) as $item) {
            $cadastros = MontaNota::cadastros($item);

            if ($cadastros->isEmpty()) {
                $faltas[] = ['texto' => "O cadastro de \"{$item->descricao}\" não existe mais.", 'onde' => 'nenhum', 'id' => null];
            }

            if ($nacional && $cadastros->map(fn (Model $c) => MontaNota::classificacao($c, $config))->unique()->count() > 1) {
                $faltas[] = ['texto' => "O pacote \"{$item->descricao}\" junta serviços com códigos fiscais diferentes. No Emissor Nacional cada nota leva um só.", 'onde' => 'nenhum', 'id' => null];
            }

            foreach ($cadastros as $cadastro) {
                $falta = array_filter($obrigatorios, fn (string $rotulo, string $campo) => blank($cadastro->{$campo}), ARRAY_FILTER_USE_BOTH);

                if ($tipo === TipoNota::Nfse && blank($cadastro->aliquota_iss) && blank($config->aliquota_iss)) {
                    $falta[] = 'alíquota de ISS';
                }

                if ($nacional) {
                    array_push($falta, ...self::codigosNacionais($cadastro, $venda, $config));
                }

                if ($falta !== []) {
                    $onde = $item->tipo === TipoItem::Pacote ? TipoItem::Procedimento : $item->tipo;
                    $faltas[] = ['texto' => "Em \"{$onde->descricaoDe($cadastro)}\", falta: ".implode(', ', $falta).'.', 'onde' => $onde->value, 'id' => $cadastro->getKey()];
                }
            }
        }

        return array_values(array_unique($faltas, SORT_REGULAR));
    }

    /** IBS e CBS: no regime normal já valem; no Simples e no MEI, a partir de 2027 (data da venda). */
    public static function exigeIbsCbs(Venda $venda, ConfiguracaoFiscal $config): bool
    {
        return $config->opSimpNac() === 1 || $venda->data->year >= 2027;
    }

    /** @return list<array{texto: string, onde: string, id: ?int}> */
    private static function doEmissorNacional(ConfiguracaoFiscal $config): array
    {
        $textos = [];
        $certificado = Credencial::ativa(Credencial::CERTIFICADO);

        if (! $certificado || $certificado->valido_ate?->toDateString() < Fuso::hoje()->toDateString()) {
            $textos[] = 'Envie um certificado digital (A1) dentro da validade.';
        }

        if ($config->opSimpNac() === 3 && blank($config->percentual_tributos_sn)) {
            $textos[] = 'Na configuração fiscal, falta: percentual de tributos do Simples.';
        }

        if ($config->ambiente === 'producao' && ! config('nfse.producao')) {
            $textos[] = 'A emissão com valor fiscal ainda não está liberada neste sistema. Use o ambiente de homologação.';
        }

        return array_map(fn (string $t) => ['texto' => $t, 'onde' => 'configuracao', 'id' => null], $textos);
    }

    /** @return list<string> o que o Emissor Nacional recusaria neste cadastro */
    private static function codigosNacionais(Model $cadastro, Venda $venda, ConfiguracaoFiscal $config): array
    {
        $numeros = fn (?string $v) => (string) preg_replace('/\D/', '', (string) $v);
        $falta = [];

        if (filled($cadastro->codigo_servico) && strlen($numeros($cadastro->codigo_servico)) !== 6) {
            $falta[] = 'código de serviço com 6 números (ex.: 06.02.01)';
        }

        $ibs = self::exigeIbsCbs($venda, $config) || (filled($cadastro->cst_ibs_cbs) && filled($cadastro->classificacao_ibs_cbs));

        if ($ibs && strlen($numeros($cadastro->nbs)) !== 9) {
            $falta[] = 'NBS com 9 números';
        }

        if ($ibs && (blank($cadastro->cst_ibs_cbs) || blank($cadastro->classificacao_ibs_cbs))) {
            $falta[] = 'CST e classificação do IBS/CBS';
        }

        if ($ibs && blank($cadastro->ind_operacao)) {
            $falta[] = 'indicador da operação (IBS/CBS)';
        }

        return $falta;
    }
}
