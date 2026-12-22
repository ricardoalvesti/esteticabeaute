<?php

namespace App\Domain\Fiscal;

use App\Domain\Fiscal\Models\NotaFiscal;

/** Um caminho de emissão (simulado, parceiro, governo). Falha de rede é exceção, nunca "rejeitada". */
interface EmissorFiscal
{
    public function emitir(NotaFiscal $nota): RespostaFiscal;

    public function consultar(NotaFiscal $nota): RespostaFiscal;

    /** Cancelada quando aceito; Autorizada com o motivo quando recusado. */
    public function cancelar(NotaFiscal $nota): RespostaFiscal;
}
