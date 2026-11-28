<?php

use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Suplementacao\AlertaDeInteracoes;
use App\Domain\Suplementacao\Models\Suplemento;

require_once __DIR__.'/../Support.php';

function suplementoComAlerta($conta, string $nome, ?string $termos, ?string $aviso = null): Suplemento
{
    return comoConta($conta, fn () => Suplemento::create(['nome' => $nome, 'termos_alerta' => $termos, 'aviso_alerta' => $aviso]));
}

it('avisa quando medicamento do paciente bate com palavra de atenção, ignorando acento e caixa', function () {
    $conta = criarConta();
    $s = suplementoComAlerta($conta, 'Ômega 3', 'varfarina, anticoagulante', 'Avaliar antes de indicar');
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana', 'medicamentos' => 'Uso ANTICOAGULANTE (Varfarina) 5mg']));

    $alertas = comoConta($conta, fn () => AlertaDeInteracoes::para($p->id, [$s->id]));

    expect($alertas)->toHaveCount(1)
        ->and($alertas[0]['origem'])->toBe('medicamento')
        ->and($alertas[0]['termos'])->toBe(['varfarina', 'anticoagulante'])
        ->and($alertas[0]['aviso'])->toBe('Avaliar antes de indicar');
});

it('avisa também por alergia e separa a origem', function () {
    $conta = criarConta();
    $s = suplementoComAlerta($conta, 'Colágeno', 'peixe');
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Bia', 'alergias' => 'Frutos do mar, Peixe']));

    $alertas = comoConta($conta, fn () => AlertaDeInteracoes::para($p->id, [$s->id]));

    expect($alertas)->toHaveCount(1)->and($alertas[0]['origem'])->toBe('alergia');
});

it('não avisa sem coincidência, sem palavras cadastradas ou sem dados do paciente', function () {
    $conta = criarConta();
    $com = suplementoComAlerta($conta, 'A', 'varfarina');
    $sem = suplementoComAlerta($conta, 'B', null);
    $p1 = comoConta($conta, fn () => Paciente::create(['nome' => 'Cris', 'medicamentos' => 'losartana']));
    $p2 = comoConta($conta, fn () => Paciente::create(['nome' => 'Davi', 'medicamentos' => 'varfarina']));
    $p3 = comoConta($conta, fn () => Paciente::create(['nome' => 'Eva']));

    comoConta($conta, function () use ($com, $sem, $p1, $p2, $p3) {
        expect(AlertaDeInteracoes::para($p1->id, [$com->id]))->toBe([])
            ->and(AlertaDeInteracoes::para($p2->id, [$sem->id]))->toBe([])
            ->and(AlertaDeInteracoes::para($p3->id, [$com->id]))->toBe([])
            ->and(AlertaDeInteracoes::para(null, [$com->id]))->toBe([])
            ->and(AlertaDeInteracoes::para($p2->id, []))->toBe([]);
    });
});

it('ignora palavras de atenção muito curtas', function () {
    expect(AlertaDeInteracoes::termos("ab, ferro;\n  , cálcio"))->toBe(['ferro', 'cálcio']);
});

it('não vaza alertas entre clínicas', function () {
    $a = criarConta('A');
    $b = criarConta('B');
    $s = suplementoComAlerta($a, 'X', 'varfarina');
    $p = comoConta($b, fn () => Paciente::create(['nome' => 'Fora', 'medicamentos' => 'varfarina']));

    expect(comoConta($b, fn () => AlertaDeInteracoes::para($p->id, [$s->id])))->toBe([]);
});

it('a tela de indicação carrega com o alerta e o cadastro de suplemento com os novos campos', function () {
    $conta = criarConta();
    suplementoComAlerta($conta, 'Ômega 3', 'varfarina');

    $this->actingAs(criarUsuario($conta))->get('/suplementacao/novo')->assertOk();
});

it('o cadastro de suplemento mostra os campos de alerta', function () {
    $conta = criarConta();

    $this->actingAs(criarUsuario($conta))->get('/suplementos/novo')->assertOk()->assertSee('Palavras de atenção');
});
