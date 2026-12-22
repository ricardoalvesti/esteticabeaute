<?php

namespace App\Domain\Financeiro;

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Financeiro\Models\CategoriaDespesa;

/** Categorias de despesa de partida. A clínica muda os nomes e cria outras. */
class CategoriasPadrao
{
    public const COMPRAS = 'compras';

    private const NOMES = ['Aluguel', 'Salários e encargos', 'Energia e água', 'Internet e telefone', 'Impostos e taxas', 'Marketing', 'Compras de produtos', 'Manutenção', 'Outros'];

    /** Pode repetir: só cria o que falta. */
    public static function criarPara(Conta $conta): void
    {
        app(ContaAtual::class)->comoConta($conta, function () {
            foreach (self::NOMES as $i => $nome) {
                if ($nome === 'Compras de produtos') {
                    CategoriaDespesa::firstOrCreate(['sistema' => self::COMPRAS], ['nome' => $nome, 'ordem' => $i + 1]);

                    continue;
                }

                CategoriaDespesa::firstOrCreate(['nome' => $nome], ['ordem' => $i + 1]);
            }
        });
    }
}
