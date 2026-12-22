<?php

namespace App\Domain\Fiscal\Canais\Nacional;

use App\Domain\Fiscal\Models\NotaFiscal;
use App\Support\Fuso;
use Illuminate\Support\Carbon;

/** Pedido de registro do evento de cancelamento (e101101). */
class PedidoCancelamento
{
    public const EVENTO = '101101';

    public const MOTIVOS = ['1' => 'Erro na emissão', '2' => 'Serviço não prestado', '9' => 'Outros'];

    public static function xml(NotaFiscal $nota, Carbon $momento): string
    {
        $codigo = isset(self::MOTIVOS[$nota->codigo_cancelamento]) ? $nota->codigo_cancelamento : '9';

        return Xml::montar('pedRegEvento', 'infPedReg', 'PRE'.$nota->chave_acesso.self::EVENTO, [
            'tpAmb' => $nota->ambiente === 'producao' ? 1 : 2,
            'verAplic' => 'ES-0.29',
            'dhEvento' => $momento->copy()->setTimezone(Fuso::nome())->format('Y-m-d\TH:i:sP'),
            'CNPJAutor' => Xml::cnpj($nota->emitente['cnpj']),
            'chNFSe' => $nota->chave_acesso,
            'e101101' => ['xDesc' => 'Cancelamento de NFS-e', 'cMotivo' => $codigo, 'xMotivo' => Xml::texto($nota->motivo_cancelamento, 255)],
        ]);
    }
}
