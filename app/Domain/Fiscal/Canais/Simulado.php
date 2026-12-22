<?php

namespace App\Domain\Fiscal\Canais;

use App\Domain\Fiscal\EmissorFiscal;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Domain\Fiscal\RespostaFiscal;
use App\Domain\Fiscal\SituacaoNota;

/** Emissor de teste: autoriza sem falar com ninguém. Nada aqui tem valor fiscal. */
class Simulado implements EmissorFiscal
{
    public function emitir(NotaFiscal $nota): RespostaFiscal
    {
        $chave = 'SIMULADA-'.strtoupper(substr(str_replace('-', '', $nota->chave), 0, 32));

        $itens = implode('', array_map(
            fn (array $i) => '<item quantidade="'.$i['quantidade'].'" valor="'.number_format($i['total'] / 100, 2, '.', '').'">'.e($nota->descricao ?? $i['descricao']).'</item>',
            $nota->itens,
        ));

        $xml = '<?xml version="1.0" encoding="UTF-8"?><notaSimulada semValorFiscal="SEM VALOR FISCAL" tipo="'.$nota->tipo->value
            .'" numero="'.$nota->numero.'" serie="'.$nota->serie.'"><chave>'.$chave.'</chave><valor>'.$nota->valor.'</valor>'.$itens.'</notaSimulada>';

        return new RespostaFiscal(SituacaoNota::Autorizada, $chave, 'SIM-'.$nota->serie.'-'.$nota->numero, xml: $xml);
    }

    public function consultar(NotaFiscal $nota): RespostaFiscal
    {
        return $this->emitir($nota);
    }

    public function cancelar(NotaFiscal $nota): RespostaFiscal
    {
        return new RespostaFiscal(SituacaoNota::Cancelada, protocolo: 'SIM-C-'.$nota->serie.'-'.$nota->numero);
    }
}
