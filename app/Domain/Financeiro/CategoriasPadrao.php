<?php

namespace App\Domain\Financeiro;

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Financeiro\Models\CategoriaDespesa;

/** Categorias de despesa de partida. A clínica muda os nomes e cria outras. */
class CategoriasPadrao
{
    public const COMPRAS = 'compras';

    public const COMISSOES = 'comissoes';

    private const NOMES = ['Aluguel', 'Salários e encargos', 'Energia e água', 'Internet e telefone', 'Impostos e taxas', 'Marketing', 'Compras de produtos', 'Manutenção', 'Outros', 'Comissões'];

    /** Só a das comissões: é o que a atualização cria, sem refazer as que a clínica renomeou. */
    public static function criarComissoes(Conta $conta): void
    {
        app(ContaAtual::class)->comoConta($conta, function () {
            // A clínica pode já ter criado uma com este nome: passa a ser a do sistema.
            if (! CategoriaDespesa::where('sistema', self::COMISSOES)->exists()) {
                CategoriaDespesa::firstOrCreate(['nome' => 'Comissões'], ['ordem' => 10])->update(['sistema' => self::COMISSOES]);
            }
        });
    }

    /** Pode repetir: só cria o que falta. */
    public static function criarPara(Conta $conta): void
    {
        app(ContaAtual::class)->comoConta($conta, function () use ($conta) {
            foreach (self::NOMES as $i => $nome) {
                if ($nome === 'Compras de produtos') {
                    CategoriaDespesa::firstOrCreate(['sistema' => self::COMPRAS], ['nome' => $nome, 'ordem' => $i + 1]);

                    continue;
                }

                if ($nome === 'Comissões') {
                    self::criarComissoes($conta);

                    continue;
                }

                CategoriaDespesa::firstOrCreate(['nome' => $nome], ['ordem' => $i + 1]);
            }
        });
    }
}
