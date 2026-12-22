<?php

use App\Domain\Financeiro\DespesaFluxo;
use App\Domain\Financeiro\Models\CategoriaDespesa;
use App\Domain\Financeiro\Models\Despesa;
use App\Models\User;
use App\Support\Fuso;
use Illuminate\Support\Str;

require_once __DIR__.'/EstoqueSupport.php';

function categoria(string $nome = 'Aluguel'): CategoriaDespesa
{
    return CategoriaDespesa::where('nome', $nome)->firstOrFail();
}

/** Lança uma despesa (R$ 100,00 vencendo hoje) e devolve a primeira parcela. */
function lancar(User $autor, array $dados = []): Despesa
{
    return DespesaFluxo::lancar($dados + [
        'chave' => (string) Str::uuid(),
        'categoria_id' => categoria()->id,
        'descricao' => 'Aluguel da sala',
        'valor' => 10000,
        'vencimento' => Fuso::hoje(),
        'vezes' => 1,
    ], $autor)->first();
}
