<?php

use App\Domain\Contas\Models\Conta;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Planos\Exceptions\LimiteDoPlanoAtingido;
use App\Domain\Planos\LimitesDoPlano;
use App\Domain\Planos\Models\Plano;
use App\Models\User;

require_once __DIR__.'/../Support.php';

function contaComPlano(?int $usuarios, ?int $pacientes): Conta
{
    $plano = Plano::create(['nome' => 'Mini', 'preco_mensal' => 10, 'limite_usuarios' => $usuarios, 'limite_pacientes' => $pacientes]);
    $conta = criarConta('Com plano');
    $conta->update(['plano_id' => $plano->id]);

    return $conta->fresh();
}

it('bloqueia o paciente além do limite do plano', function () {
    $conta = contaComPlano(null, 2);

    comoConta($conta, function () {
        Paciente::create(['nome' => 'Um']);
        Paciente::create(['nome' => 'Dois']);

        expect(LimitesDoPlano::pacientesEsgotado(auth()->user()?->conta ?? Conta::with('plano')->first()))->toBeTrue();
        Paciente::create(['nome' => 'Três']);
    });
})->throws(LimiteDoPlanoAtingido::class, 'permite até 2 pacientes');

it('excluir um paciente libera uma vaga', function () {
    $conta = contaComPlano(null, 1);

    comoConta($conta, function () {
        $p = Paciente::create(['nome' => 'Um']);
        $p->delete();

        expect(Paciente::create(['nome' => 'Dois']))->toBeInstanceOf(Paciente::class);
    });
});

it('plano sem limite ou clínica sem plano não restringem', function () {
    $semLimite = contaComPlano(null, null);
    $semPlano = criarConta('Sem plano');

    foreach ([$semLimite, $semPlano] as $conta) {
        comoConta($conta, function () {
            foreach (range(1, 5) as $i) {
                Paciente::create(['nome' => "P{$i}"]);
            }
        });
        expect(LimitesDoPlano::pacientesEsgotado($conta))->toBeFalse()->and(LimitesDoPlano::resumoPacientes($conta))->toBeNull();
    }
});

it('o limite de uma clínica não conta pacientes de outra', function () {
    $a = contaComPlano(null, 1);
    $b = criarConta('Outra');
    comoConta($b, fn () => Paciente::create(['nome' => 'Da outra']));

    comoConta($a, fn () => Paciente::create(['nome' => 'Da A']));
    expect(comoConta($a, fn () => LimitesDoPlano::usoPacientes($a)))->toBe(1);
});

it('bloqueia usuário ativo além do limite e permite inativo', function () {
    $conta = contaComPlano(1, null);
    criarUsuario($conta);

    expect(fn () => criarUsuario($conta))->toThrow(LimiteDoPlanoAtingido::class, 'permite até 1 usuários ativos');

    $inativo = User::create(['conta_id' => $conta->id, 'name' => 'Inativo', 'email' => 'i@teste.local', 'password' => 'senha-de-teste', 'ativo' => false]);
    expect($inativo->exists)->toBeTrue();

    $inativo->ativo = true;
    expect(fn () => $inativo->save())->toThrow(LimiteDoPlanoAtingido::class);
});

it('salvar outros dados do usuário no limite não é bloqueado (ex.: login, senha)', function () {
    $conta = contaComPlano(1, null);
    $u = criarUsuario($conta);

    $u->update(['name' => 'Novo nome', 'password' => 'outra-senha-123']);

    expect($u->fresh()->name)->toBe('Novo nome');
});

it('mostra o uso do plano e avisa no limite em Pacientes', function () {
    $conta = contaComPlano(null, 1);
    comoConta($conta, fn () => Paciente::create(['nome' => 'Um']));
    $usuario = criarUsuario($conta);

    $this->actingAs($usuario)->get('/pacientes')->assertOk()->assertSee('Você usa 1 de 1 pacientes do plano Mini');
});

it('a tela de novo paciente volta para a lista quando o plano está no limite', function () {
    $conta = contaComPlano(null, 1);
    comoConta($conta, fn () => Paciente::create(['nome' => 'Um']));

    $this->actingAs(criarUsuario($conta))->get('/pacientes/novo')->assertRedirect('/pacientes');
});

it('a tela de novo paciente abre quando há vaga', function () {
    $conta = contaComPlano(null, 5);

    $this->actingAs(criarUsuario($conta))->get('/pacientes/novo')->assertOk();
});
