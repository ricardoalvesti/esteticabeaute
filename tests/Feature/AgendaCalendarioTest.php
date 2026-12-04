<?php

use App\Domain\Atendimentos\GradeAgenda;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Pacientes\Models\Paciente;
use App\Filament\Clinica\Pages\Agenda;
use App\Filament\Clinica\Pages\ConfiguracaoAgenda;
use App\Support\Fuso;
use Livewire\Livewire;

require_once __DIR__.'/../Support.php';

it('coloca atendimentos sobrepostos lado a lado', function () {
    $f = GradeAgenda::faixas([
        ['id' => 1, 'ini' => 540, 'fim' => 600],
        ['id' => 2, 'ini' => 570, 'fim' => 630],
        ['id' => 3, 'ini' => 660, 'fim' => 720],
    ]);

    expect($f[1])->toBe(['faixa' => 0, 'faixas' => 2])
        ->and($f[2])->toBe(['faixa' => 1, 'faixas' => 2])
        ->and($f[3])->toBe(['faixa' => 0, 'faixas' => 1]);
});

it('amplia a janela de horas para não esconder atendimento fora do expediente', function () {
    expect(GradeAgenda::janela(8, 18, []))->toBe([8, 18])
        ->and(GradeAgenda::janela(8, 18, [['ini' => 7 * 60 + 30, 'fim' => 8 * 60 + 30], ['ini' => 19 * 60, 'fim' => 20 * 60 + 10]]))->toBe([7, 21]);
});

it('abre a agenda com calendário', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana Souza']));
    comoConta($conta, fn () => Atendimento::create(['paciente_id' => $p->id, 'data_hora' => Fuso::hoje()->setTime(10, 0)]));

    $this->actingAs(criarUsuario($conta))->get('/agenda')->assertOk()->assertSee('Ana Souza')->assertSee('Semana');
});

it('troca para a semana e marca atendimento como realizado', function () {
    $conta = criarConta();
    $user = criarUsuario($conta);
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana Souza']));
    $a = comoConta($conta, fn () => Atendimento::create(['paciente_id' => $p->id, 'data_hora' => Fuso::hoje()->setTime(10, 0)]));

    $this->actingAs($user);
    comoConta($conta, function () use ($a) {
        Livewire::test(Agenda::class)->call('definirModo', 'semana')->assertSet('modo', 'semana')->call('marcar', $a->id, 'realizado');
        expect($a->refresh()->status->value)->toBe('realizado');
    });
});

it('administrador salva a semana e o horário da clínica', function () {
    $conta = criarConta();
    $this->actingAs(criarUsuario($conta));

    comoConta($conta, function () use ($conta) {
        Livewire::test(ConfiguracaoAgenda::class)
            ->set('data.agenda_inicio_semana', 1)->set('data.agenda_hora_inicio', 9)->set('data.agenda_hora_fim', 19)
            ->call('salvar');

        expect($conta->refresh()->only(['agenda_inicio_semana', 'agenda_hora_inicio', 'agenda_hora_fim']))
            ->toBe(['agenda_inicio_semana' => 1, 'agenda_hora_inicio' => 9, 'agenda_hora_fim' => 19]);
    });
});
