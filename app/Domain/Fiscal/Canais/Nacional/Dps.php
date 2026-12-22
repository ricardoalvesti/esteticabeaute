<?php

namespace App\Domain\Fiscal\Canais\Nacional;

use App\Domain\Fiscal\Models\ConfiguracaoFiscal;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Support\Fuso;
use Illuminate\Support\Carbon;

/**
 * A Declaração de Prestação de Serviço (leiaute 1.02) a partir da foto guardada na nota.
 * `pAliq` não vai: com o município ativo no padrão nacional e sem retenção, o governo a calcula
 * e recusa quem informa (regras E0600, E0617, E0625 e E0635 do Anexo I).
 */
class Dps
{
    public static function id(NotaFiscal $nota): string
    {
        return 'DPS'.$nota->emitente['codigo_ibge'].'2'.str_pad(Xml::cnpj($nota->emitente['cnpj']), 14, '0', STR_PAD_LEFT)
            .str_pad((string) $nota->serie, 5, '0', STR_PAD_LEFT).str_pad((string) $nota->numero, 15, '0', STR_PAD_LEFT);
    }

    public static function xml(NotaFiscal $nota, Carbon $emissao): string
    {
        $emitente = $nota->emitente;
        $item = $nota->itens[0];
        $regime = new ConfiguracaoFiscal(['regime' => $emitente['regime'] ?? null, 'apuracao_sn' => $emitente['apuracao_sn'] ?? null]);
        $simples = $regime->opSimpNac() === 3;
        $momento = $emissao->copy()->setTimezone(Fuso::nome());
        $competencia = min($nota->venda->data->format('Y-m-d'), $momento->format('Y-m-d'));
        $nbs = Xml::numeros($item['nbs'] ?? null);
        $ibs = filled($item['cst_ibs_cbs'] ?? null) && filled($item['classificacao_ibs_cbs'] ?? null);

        return Xml::montar('DPS', 'infDPS', self::id($nota), [
            'tpAmb' => $nota->ambiente === 'producao' ? 1 : 2,
            'dhEmi' => $momento->format('Y-m-d\TH:i:sP'),
            'verAplic' => 'ES-0.29',
            'serie' => $nota->serie,
            'nDPS' => $nota->numero,
            'dCompet' => $competencia,
            'tpEmit' => 1,
            'finNFSe' => '0',
            'cLocEmi' => $emitente['codigo_ibge'],
            'prest' => [
                'CNPJ' => Xml::cnpj($emitente['cnpj']),
                'IM' => Xml::texto($emitente['inscricao_municipal'] ?? null, 15),
                'regTrib' => ['opSimpNac' => $regime->opSimpNac(), 'regApTribSN' => $regime->regApTribSN(), 'regEspTrib' => '0'],
            ],
            'toma' => self::tomador($nota->tomador),
            'indDest' => '0',
            'serv' => [
                'locPrest' => ['cLocPrestacao' => $emitente['codigo_ibge']],
                'cServ' => [
                    'cTribNac' => Xml::numeros($item['codigo_servico']),
                    'cNBS' => strlen($nbs) === 9 ? $nbs : null,
                    // Único por nota: é o que permite reconhecer o nosso envio no governo.
                    'cIntContrib' => substr(str_replace('-', '', (string) $nota->chave), 0, 20),
                    'xDescServ' => Xml::texto($nota->descricao, 2000),
                ],
            ],
            'valores' => [
                'vServPrest' => ['vServ' => number_format((float) $nota->valor, 2, '.', '')],
                'trib' => [
                    'tribMun' => ['tribISSQN' => 1, 'tpRetISSQN' => 1],
                    'totTrib' => $simples
                        ? ['pTotTribSN' => number_format((float) ($emitente['percentual_tributos_sn'] ?? 0), 2, '.', '')]
                        : ['indTotTrib' => '0'],
                ],
            ],
            'IBSCBS' => $ibs ? [
                'cIndOp' => $item['ind_operacao'] ?? null,
                'valores' => ['trib' => ['CST' => $item['cst_ibs_cbs'], 'cClassTrib' => $item['classificacao_ibs_cbs']]],
            ] : null,
        ]);
    }

    /** Sem CPF a nota sai sem tomador. O endereço só vai quando está completo. */
    private static function tomador(array $dados): ?array
    {
        $cpf = Xml::numeros($dados['cpf'] ?? null);
        $nome = Xml::texto($dados['nome'] ?? null, 300);

        if (strlen($cpf) !== 11 || $nome === null) {
            return null;
        }

        $municipio = Xml::numeros($dados['codigo_ibge'] ?? null);
        $cep = Xml::numeros($dados['cep'] ?? null);
        $rua = Xml::texto($dados['logradouro'] ?? null, 255);
        $numero = Xml::texto($dados['numero'] ?? null, 60);
        $bairro = Xml::texto($dados['bairro'] ?? null, 60);
        $completo = strlen($municipio) === 7 && strlen($cep) === 8 && $rua && $numero && $bairro;

        return [
            'CPF' => $cpf,
            'xNome' => $nome,
            'end' => $completo ? [
                'endNac' => ['cMun' => $municipio, 'CEP' => $cep],
                'xLgr' => $rua, 'nro' => $numero, 'xCpl' => Xml::texto($dados['complemento'] ?? null, 156), 'xBairro' => $bairro,
            ] : null,
        ];
    }
}
