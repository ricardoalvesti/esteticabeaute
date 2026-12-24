<?php

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Inicio\PainelInicio;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Filament\Clinica\Widgets\AgendaDeHoje;
use App\Filament\Clinica\Widgets\CabecalhoInicio;
use App\Filament\Clinica\Widgets\RetornosParaCombinar;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

require_once __DIR__.'/../FichaSupport.php';

/** 18/12/2026, 10:15 em Fortaleza (13:15 UTC). Dados fictícios. */
beforeEach(function () {
    config(['app.fuso' => 'America/Fortaleza']);
    Carbon::setTestNow(Carbon::parse('2026-12-18 13:15:00', 'UTC'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
});

afterEach(fn () => Carbon::setTestNow());

function atendimentoInicio($conta, string $nome, string $quando, StatusAtendimento $status = StatusAtendimento::Agendado): Atendimento
{
    return comoConta($conta, function () use ($nome, $quando, $status) {
        $p = Paciente::create(['nome' => $nome, 'telefone' => '(85) 98811-2233']);
        $proc = Procedimento::firstOrCreate(['nome' => 'Toxina botulínica'], ['intervalo_manutencao_meses' => 4]);

        return Atendimento::create(['paciente_id' => $p->id, 'procedimento_id' => $proc->id, 'data_hora' => $quando, 'status' => $status]);
    });
}

it('mostra o resumo do dia e o próximo paciente em destaque', function () {
    atendimentoInicio($this->conta, 'Camila Lima', '2026-12-18 09:00:00', StatusAtendimento::Realizado);
    atendimentoInicio($this->conta, 'Mariana Costa', '2026-12-18 10:30:00');
    atendimentoInicio($this->conta, 'Juliana Rocha', '2026-12-18 14:00:00');
    atendimentoInicio($this->conta, 'Larissa Mendes', '2026-12-19 09:00:00');
    atendimentoInicio($this->conta, 'Cancelada Teste', '2026-12-18 11:00:00', StatusAtendimento::Cancelado);

    $this->actingAs($this->user);

    comoConta($this->conta, function () {
        Livewire::test(CabecalhoInicio::class)->assertSee('3 atendimentos')->assertSee('1 já resolvido')->assertSee('10:30');
        Livewire::test(AgendaDeHoje::class)
            ->assertSeeInOrder(['Próximo · em 15 min', 'Mariana Costa', 'Juliana Rocha', 'Camila Lima', 'Amanhã', 'Larissa Mendes'])
            ->assertDontSee('Cancelada Teste');
    });
});

it('marca realizado e falta em um toque', function () {
    $a = atendimentoInicio($this->conta, 'Mariana Costa', '2026-12-18 10:30:00');
    $b = atendimentoInicio($this->conta, 'Juliana Rocha', '2026-12-18 14:00:00');

    $this->actingAs($this->user);

    comoConta($this->conta, fn () => Livewire::test(AgendaDeHoje::class)
        ->call('marcar', $a->id, 'realizado')
        ->call('marcar', $b->id, 'faltou')
        ->assertDispatched('es-inicio-atualizar')
        ->call('marcar', $b->id, 'cancelado'));

    expect($a->fresh()->status)->toBe(StatusAtendimento::Realizado)
        ->and($a->fresh()->retorno_previsto_em)->not->toBeNull()
        ->and($b->fresh()->status)->toBe(StatusAtendimento::Faltou);
});

it('não marca atendimento de outra clínica', function () {
    $outra = criarConta('Outra Clínica');
    $alheio = atendimentoInicio($outra, 'Paciente Alheia', '2026-12-18 10:30:00');

    $this->actingAs($this->user);
    comoConta($this->conta, fn () => Livewire::test(AgendaDeHoje::class)->call('marcar', $alheio->id, 'realizado'));

    expect(comoConta($outra, fn () => $alheio->fresh()->status))->toBe(StatusAtendimento::Agendado);
});

it('agrupa os retornos com os atrasados primeiro', function () {
    atendimentoInicio($this->conta, 'Ana Vieira', '2026-08-06 10:00:00', StatusAtendimento::Realizado);      // venceu 06/12
    atendimentoInicio($this->conta, 'Gabriela Torres', '2026-08-21 10:00:00', StatusAtendimento::Realizado); // vence 21/12
    atendimentoInicio($this->conta, 'Tânia Reis', '2026-09-10 10:00:00', StatusAtendimento::Realizado);      // vence 10/01

    comoConta($this->conta, function () {
        $g = app(PainelInicio::class)->retornos();

        expect($g['atrasados']->pluck('paciente.nome')->all())->toBe(['Ana Vieira'])
            ->and($g['semana']->pluck('paciente.nome')->all())->toBe(['Gabriela Torres'])
            ->and($g['depois']->pluck('paciente.nome')->all())->toBe(['Tânia Reis'])
            ->and(PainelInicio::textoRetorno($g['atrasados'][0]))->toBe('venceu há 12 dias');
    });

    $this->actingAs($this->user);
    comoConta($this->conta, fn () => Livewire::test(RetornosParaCombinar::class)
        ->assertSeeInOrder(['Atrasados · 1', 'Ana Vieira', 'Esta semana · 1', 'Gabriela Torres', 'Próximas semanas · 1', 'Tânia Reis']));
});

it('conta os números do mês e avisa as fichas pendentes', function () {
    atendimentoInicio($this->conta, 'Camila Lima', '2026-12-02 09:00:00', StatusAtendimento::Realizado);
    atendimentoInicio($this->conta, 'Beatriz Faria', '2026-12-03 09:00:00', StatusAtendimento::Faltou);
    atendimentoInicio($this->conta, 'Mês Passado', '2026-11-28 09:00:00', StatusAtendimento::Realizado);

    fichaPronta($this->conta);

    comoConta($this->conta, function () {
        Paciente::query()->where('nome', 'Mês Passado')->update(['created_at' => '2026-11-28 12:00:00']);
        expect(app(PainelInicio::class)->numerosDoMes())->toBe(['atendimentos' => 1, 'novos' => 3, 'faltas' => 1])
            ->and(app(PainelInicio::class)->pendencias())->toBe(['1 ficha ainda sem assinatura do paciente']);
    });

    $this->actingAs($this->user);
    comoConta($this->conta, fn () => Livewire::test(RetornosParaCombinar::class)
        ->assertSee('1 ficha ainda sem assinatura do paciente')->assertSee('pacientes novos no mês'));
});

it('abre a tela Início', function () {
    atendimentoInicio($this->conta, 'Mariana Costa', '2026-12-18 10:30:00');

    $this->actingAs($this->user)->get('/inicio')->assertOk()->assertSee('Agenda de hoje')->assertSee('Retornos para combinar')->assertSee('Mariana Costa');
});
