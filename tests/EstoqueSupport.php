<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Estoque\CompraFluxo;
use App\Domain\Estoque\Models\Compra;
use App\Domain\Estoque\Models\Fornecedor;
use App\Domain\Produtos\Models\Produto;
use App\Models\User;
use App\Support\Fuso;
use Illuminate\Support\Str;

require_once __DIR__.'/FinanceiroSupport.php';

function ligarEstoque(): void
{
    Conta::findOrFail(app(ContaAtual::class)->id())->update(['controla_estoque' => true]);
}

/** Produto controlado desde o começo do ano: frasco de 100 U. */
function produtoControlado(array $dados = []): Produto
{
    return Produto::create($dados + ['descricao' => 'Toxina '.Str::random(6), 'unidade' => 'U', 'conteudo' => 100, 'controla_estoque_desde' => '2026-01-01']);
}

/** Compra de um produto. `$item` troca campos do item (quantidade, custo em centavos, lote, validade). */
function comprar(User $autor, Produto $produto, array $item = [], array $dados = []): Compra
{
    return CompraFluxo::registrar($dados + [
        'chave' => (string) Str::uuid(),
        'fornecedor_id' => Fornecedor::firstOrCreate(['nome' => 'Distribuidora Fictícia'])->id,
        'data' => Fuso::hoje(),
        'itens' => [$item + ['produto_id' => $produto->id, 'quantidade' => 1, 'custo' => 80000, 'lote' => null, 'validade' => null]],
    ], $autor);
}
