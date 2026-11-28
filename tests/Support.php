<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Contas\StatusConta;
use App\Models\User;

function criarConta(string $nome = 'Clínica Teste', StatusConta $status = StatusConta::Ativa): Conta
{
    return Conta::create(['nome' => $nome, 'email' => str($nome)->slug().'@teste.local', 'status' => $status]);
}

function criarUsuario(Conta $conta, PapelUsuario $papel = PapelUsuario::Admin): User
{
    return User::create([
        'conta_id' => $conta->id,
        'name' => 'Usuária '.$papel->value,
        'email' => fake()->unique()->safeEmail(),
        'password' => 'senha-de-teste',
        'papel' => $papel,
        'ativo' => true,
    ]);
}

function comoConta(Conta $conta, callable $fn): mixed
{
    return app(ContaAtual::class)->comoConta($conta, $fn);
}
