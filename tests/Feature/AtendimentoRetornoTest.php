<?php

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;

require_once __DIR__.'/../Support.php';

beforeEach(function () {
    $this->conta = criarConta();
});

function novoAtendimento($conta, ?int $meses, StatusAtendimento $status): Atendimento
{
    return comoConta($conta, function () use ($meses, $status) {
        $paciente = Paciente::create(['nome' => 'Paciente']);
        $proc = Procedimento::create(['nome' => 'Procedimento', 'intervalo_manutencao_meses' => $meses]);

        return Atendimento::create([
            'paciente_id' => $paciente->id,
            'procedimento_id' => $proc->id,
            'data_hora' => '2026-01-31 10:00:00',
            'status' => $status,
        ]);
    });
}

it('calcula o retorno ao realizar o atendimento', function () {
    $a = novoAtendimento($this->conta, 4, StatusAtendimento::Realizado);

    expect($a->retorno_previsto_em->toDateString())->toBe('2026-05-31');
});

it('não estoura o fim do mês ao somar meses', function () {
    $a = novoAtendimento($this->conta, 1, StatusAtendimento::Realizado);

    expect($a->retorno_previsto_em->toDateString())->toBe('2026-02-28');
});

it('não calcula retorno enquanto está agendado', function () {
    $a = novoAtendimento($this->conta, 4, StatusAtendimento::Agendado);

    expect($a->retorno_previsto_em)->toBeNull();
});

it('não calcula retorno sem intervalo de manutenção', function () {
    $a = novoAtendimento($this->conta, null, StatusAtendimento::Realizado);

    expect($a->retorno_previsto_em)->toBeNull();
});

it('calcula o retorno quando o status muda para realizado', function () {
    $a = novoAtendimento($this->conta, 3, StatusAtendimento::Agendado);

    comoConta($this->conta, fn () => $a->update(['status' => StatusAtendimento::Realizado]));

    expect($a->fresh()->retorno_previsto_em->toDateString())->toBe('2026-04-30');
});
