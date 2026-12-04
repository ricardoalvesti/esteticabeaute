<?php

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Protocolos\Models\Acompanhamento;
use App\Domain\Protocolos\Models\Protocolo;
use App\Domain\Protocolos\StatusAcompanhamento;
use App\Filament\Clinica\Resources\Protocolos\Pages\CreateAcompanhamento;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

require_once __DIR__.'/../Support.php';

/** Protocolo de 3 etapas (dias 0, 7 e 21), repetindo a cada 4 meses. */
function protocoloPronto($conta, ?int $recorrencia = 4): array
{
    return comoConta($conta, function () use ($recorrencia) {
        $proc = Procedimento::create(['nome' => 'Procedimento']);
        $p = Protocolo::create(['nome' => 'Protocolo teste', 'recorrencia_meses' => $recorrencia]);
        $p->etapas()->create(['titulo' => 'Sessão 1', 'procedimento_id' => $proc->id, 'dias_apos_inicio' => 0, 'ordem' => 1]);
        $p->etapas()->create(['titulo' => 'Sessão 2', 'procedimento_id' => $proc->id, 'dias_apos_inicio' => 7, 'ordem' => 2]);
        $p->etapas()->create(['titulo' => 'Revisão', 'dias_apos_inicio' => 21, 'ordem' => 3]);

        return [$p, Paciente::create(['nome' => 'Marina'])];
    });
}

it('cria a agenda de todas as etapas ao iniciar o protocolo', function () {
    $conta = criarConta();
    [$protocolo, $paciente] = protocoloPronto($conta);

    $acomp = comoConta($conta, fn () => Acompanhamento::iniciar($paciente, $protocolo, Carbon::parse('2026-03-02 09:00')));

    $sessoes = comoConta($conta, fn () => $acomp->atendimentos()->get());

    expect($sessoes)->toHaveCount(3)
        ->and($sessoes->pluck('data_hora')->map->toDateString()->all())->toBe(['2026-03-02', '2026-03-09', '2026-03-23'])
        ->and($sessoes->pluck('etapa')->all())->toBe(['Sessão 1', 'Sessão 2', 'Revisão'])
        ->and($sessoes->pluck('ultima_do_protocolo')->all())->toBe([false, false, true])
        ->and($sessoes->every(fn ($s) => $s->status === StatusAtendimento::Agendado))->toBeTrue();
});

it('recusa iniciar protocolo sem etapas', function () {
    $conta = criarConta();
    [$vazio, $paciente] = comoConta($conta, fn () => [Protocolo::create(['nome' => 'Vazio']), Paciente::create(['nome' => 'X'])]);

    comoConta($conta, fn () => Acompanhamento::iniciar($paciente, $vazio, Fuso::agora()));
})->throws(InvalidArgumentException::class);

it('só a última sessão gera retorno, pela recorrência do protocolo, e conclui o acompanhamento', function () {
    $conta = criarConta();
    [$protocolo, $paciente] = protocoloPronto($conta, 4);

    comoConta($conta, function () use ($protocolo, $paciente) {
        $acomp = Acompanhamento::iniciar($paciente, $protocolo, Carbon::parse('2026-03-02 09:00'));
        [$s1, $s2, $s3] = $acomp->atendimentos()->get()->all();

        $s1->update(['status' => StatusAtendimento::Realizado]);
        $s2->update(['status' => StatusAtendimento::Realizado]);

        expect($s1->fresh()->retorno_previsto_em)->toBeNull()
            ->and($s2->fresh()->retorno_previsto_em)->toBeNull()
            ->and($acomp->fresh()->status)->toBe(StatusAcompanhamento::Ativo);

        $s3->update(['status' => StatusAtendimento::Realizado]);

        expect($s3->fresh()->retorno_previsto_em->toDateString())->toBe('2026-07-23')
            ->and($acomp->fresh()->status)->toBe(StatusAcompanhamento::Concluido)
            ->and($acomp->fresh()->progresso())->toBe(['feitas' => 3, 'total' => 3]);
    });
});

it('não gera retorno quando o protocolo não repete', function () {
    $conta = criarConta();
    [$protocolo, $paciente] = protocoloPronto($conta, null);

    comoConta($conta, function () use ($protocolo, $paciente) {
        $ultima = Acompanhamento::iniciar($paciente, $protocolo, Fuso::agora())->atendimentos()->get()->last();
        $ultima->update(['status' => StatusAtendimento::Realizado]);

        expect($ultima->fresh()->retorno_previsto_em)->toBeNull();
    });
});

it('cancelar mantém o realizado e cancela só o que estava agendado', function () {
    $conta = criarConta();
    [$protocolo, $paciente] = protocoloPronto($conta);

    comoConta($conta, function () use ($protocolo, $paciente) {
        $acomp = Acompanhamento::iniciar($paciente, $protocolo, Fuso::agora()->addDay());
        $acomp->atendimentos()->first()->update(['status' => StatusAtendimento::Realizado]);

        $acomp->cancelar();

        $status = $acomp->atendimentos()->get()->pluck('status')->map->value->all();
        expect($status)->toBe(['realizado', 'cancelado', 'cancelado'])
            ->and($acomp->fresh()->status)->toBe(StatusAcompanhamento::Cancelado);
    });
});

it('isola protocolos e acompanhamentos entre clínicas', function () {
    $a = criarConta('A');
    $b = criarConta('B');
    [$protocolo, $paciente] = protocoloPronto($a);
    comoConta($a, fn () => Acompanhamento::iniciar($paciente, $protocolo, Fuso::agora()));

    expect(comoConta($b, fn () => Protocolo::count() + Acompanhamento::count() + Atendimento::count()))->toBe(0);
});

it('carrega as telas de protocolos', function (string $url) {
    $this->actingAs(criarUsuario(criarConta()))->get($url)->assertOk();
})->with(['/protocolos', '/protocolos/novo', '/acompanhamentos', '/acompanhamentos/novo']);

it('inicia o protocolo pela tela e abre as sessões', function () {
    $conta = criarConta();
    $user = criarUsuario($conta);
    [$protocolo, $paciente] = protocoloPronto($conta);

    $this->actingAs($user);
    app(\App\Domain\Contas\ContaAtual::class)->definir($conta);

    Livewire::test(CreateAcompanhamento::class)
        ->fillForm(['paciente_id' => $paciente->id, 'protocolo_id' => $protocolo->id, 'iniciado_em' => '2026-03-02 09:00'])
        ->call('create')
        ->assertHasNoFormErrors();

    $acomp = Acompanhamento::first();
    expect($acomp)->not->toBeNull()->and($acomp->atendimentos)->toHaveCount(3);

    $this->get("/acompanhamentos/{$acomp->id}")->assertOk();
});
