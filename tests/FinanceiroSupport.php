<?php

use App\Domain\Financeiro\Models\FormaPagamento;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Models\User;
use Illuminate\Support\Str;

require_once __DIR__.'/Support.php';

function forma(string $nome = 'Pix'): FormaPagamento
{
    return FormaPagamento::where('nome', $nome)->firstOrFail();
}

/** Venda de um procedimento novo (sob a clínica ativa). `$dados` troca qualquer campo do registro. */
function vender(User $autor, int $preco = 18000, array $dados = []): Venda
{
    $procedimento = Procedimento::create(['nome' => 'Procedimento '.Str::random(8), 'preco' => '180.00', 'custo' => '40.00']);

    return VendaFluxo::registrar($dados + [
        'chave' => (string) Str::uuid(),
        'paciente_id' => $dados['paciente_id'] ?? Paciente::create(['nome' => 'Marina Fictícia', 'telefone' => '(85) 98811-2233'])->id,
        'itens' => [['tipo' => 'procedimento', 'id' => $procedimento->id, 'quantidade' => 1, 'preco' => $preco]],
        'condicao' => 'agora',
        'forma_pagamento_id' => forma()->id,
    ], $autor);
}
