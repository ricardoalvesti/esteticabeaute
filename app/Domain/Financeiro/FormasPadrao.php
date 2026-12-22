<?php

namespace App\Domain\Financeiro;

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Financeiro\Models\FormaPagamento;

/** Formas de pagamento de partida. As taxas começam em zero: cada clínica informa as da sua maquininha. */
class FormasPadrao
{
    private const FORMAS = [
        ['Pix', TipoForma::Pix, 0],
        ['Dinheiro', TipoForma::Dinheiro, 0],
        ['Cartão de débito', TipoForma::Debito, 1],
        ['Crédito à vista', TipoForma::Credito, 30],
        ['Crédito parcelado', TipoForma::Credito, 30],
    ];

    /** Pode repetir: só cria o que falta. */
    public static function criarPara(Conta $conta): void
    {
        app(ContaAtual::class)->comoConta($conta, function () {
            foreach (self::FORMAS as $i => [$nome, $tipo, $dias]) {
                FormaPagamento::firstOrCreate(['nome' => $nome], ['tipo' => $tipo, 'dias_para_receber' => $dias, 'ordem' => $i + 1]);
            }
        });
    }
}
