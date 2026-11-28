<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Exceptions\ContaDiferenteDaAtual;
use App\Domain\Contas\Exceptions\SemContaAtiva;
use App\Domain\Pacientes\Models\Paciente;

require_once __DIR__.'/../Support.php';

it('mostra a cada clínica só os seus pacientes', function () {
    $a = criarConta('Clínica A');
    $b = criarConta('Clínica B');

    comoConta($a, fn () => Paciente::create(['nome' => 'Paciente da A']));
    comoConta($b, fn () => Paciente::create(['nome' => 'Paciente da B']));

    expect(comoConta($a, fn () => Paciente::pluck('nome')->all()))->toBe(['Paciente da A'])
        ->and(comoConta($b, fn () => Paciente::pluck('nome')->all()))->toBe(['Paciente da B']);
});

it('não devolve nada quando não há clínica ativa', function () {
    $a = criarConta();
    comoConta($a, fn () => Paciente::create(['nome' => 'Alguém']));

    app(ContaAtual::class)->limpar();

    expect(Paciente::count())->toBe(0);
});

it('recusa gravar sem clínica ativa', function () {
    app(ContaAtual::class)->limpar();

    Paciente::create(['nome' => 'Sem clínica']);
})->throws(SemContaAtiva::class);

it('recusa gravar dado de outra clínica', function () {
    $a = criarConta('A');
    $b = criarConta('B');

    comoConta($a, fn () => Paciente::forceCreate(['nome' => 'Intruso', 'conta_id' => $b->id]));
})->throws(ContaDiferenteDaAtual::class);

it('restaura a clínica anterior depois de trocar', function () {
    $a = criarConta('A');
    $b = criarConta('B');
    $atual = app(ContaAtual::class);

    $atual->definir($a);
    comoConta($b, fn () => null);

    expect($atual->id())->toBe($a->id);
});
