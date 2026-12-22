<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\ContaAtual;
use App\Domain\Pacientes\Models\Paciente;
use App\Filament\Clinica\Pages\Agenda;
use App\Filament\Clinica\Resources\Atendimentos\Pages\ListAtendimentos;
use App\Domain\Financeiro\Models\Venda;
use App\Filament\Clinica\Resources\Financeiro\Pages\CreateVenda;
use App\Filament\Clinica\Resources\Financeiro\VendaResource;
use App\Filament\Clinica\Widgets\AgendaDeHoje;
use App\Support\Fuso;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__.'/../FinanceiroSupport.php';

beforeEach(function () {
    $this->travelTo(now()->setTime(15, 0));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->agendar = fn (string $status = 'agendado') => Atendimento::create([
        'paciente_id' => Paciente::create(['nome' => fake()->unique()->name()])->id, 'data_hora' => Fuso::agora(), 'status' => $status,
    ]);
});

/** Nomes dos botões do último aviso. */
function botoesDoAviso(): array
{
    app(\Filament\Notifications\NotificationMailbox::class)->flush();
    $caixa = new \Filament\Notifications\Livewire\Notifications;
    $caixa->mount();
    $caixa->pullNotifications();
    $ultimo = collect($caixa->notifications->toArray())->last();
    expect($ultimo)->not->toBeNull();

    return array_column($ultimo['actions'] ?? [], 'name');
}

it('ao marcar Realizado o aviso oferece Cobrar a quem vende', function (PapelUsuario $papel, array $botoes, string $tela) {
    $this->actingAs(criarUsuario($this->conta, $papel));
    $a = ($this->agendar)();

    $tela === 'lista'
        ? Livewire::test(ListAtendimentos::class)->callTableAction('realizado', $a)
        : Livewire::test($tela)->call('marcar', $a->id, 'realizado');

    expect(botoesDoAviso())->toBe($botoes);
})->with([[PapelUsuario::Recepcao, ['cobrar']], [PapelUsuario::Profissional, []]])->with(['lista', Agenda::class, AgendaDeHoje::class]);

it('falta não oferece cobrança', function () {
    $this->actingAs($this->user);
    Livewire::test(AgendaDeHoje::class)->call('marcar', ($this->agendar)()->id, 'faltou');

    expect(botoesDoAviso())->toBe([]);
});

it('a lista mostra Cobrar ou Cobrado', function () {
    $this->actingAs($this->user);
    [$agendado, $faltou, $realizado, $cobrado] = array_map($this->agendar, ['agendado', 'faltou', 'realizado', 'realizado']);
    $v = vender($this->user, 100, ['paciente_id' => $cobrado->paciente_id, 'atendimento_id' => $cobrado->id]);

    Livewire::test(ListAtendimentos::class)
        ->assertTableActionHidden('cobrar', $agendado)->assertTableActionHidden('cobrar', $faltou)
        ->assertTableActionHasUrl('cobrar', VendaResource::urlCobrar($realizado), $realizado)->assertTableActionHidden('cobrado', $realizado)
        ->assertTableActionHidden('cobrar', $cobrado)->assertTableActionHasUrl('cobrado', VendaResource::getUrl('view', ['record' => $v]), $cobrado);

    Livewire::test(AgendaDeHoje::class)->assertSeeHtml(e(VendaResource::urlCobrar($realizado)))->assertSee('Cobrado')
        ->assertDontSeeHtml(e(VendaResource::urlCobrar($cobrado)));

    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Profissional));
    Livewire::test(ListAtendimentos::class)->assertTableActionHidden('cobrar', $realizado)->assertTableActionHidden('cobrado', $cobrado);
    Livewire::test(AgendaDeHoje::class)->assertDontSee('Cobrar')->assertDontSee('Cobrado');
});

it('o Início não faz uma consulta por atendimento', function () {
    $this->actingAs($this->user);
    $contar = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(AgendaDeHoje::class);

        return count(DB::getQueryLog());
    };
    array_map($this->agendar, ['realizado', 'realizado']);
    $contar();
    $com2 = $contar();
    array_map($this->agendar, array_fill(0, 8, 'realizado'));

    expect($contar())->toBe($com2);
});

it('paciente excluído depois do atendimento ainda pode ser cobrado', function () {
    $this->actingAs($this->user);
    $a = ($this->agendar)('realizado');
    $a->paciente->delete();
    $proc = \App\Domain\Procedimentos\Models\Procedimento::create(['nome' => 'Avaliação', 'preco' => '100.00']);
    $a->update(['procedimento_id' => $proc->id]);

    Livewire::withQueryParams(['atendimento' => $a->id])->test(CreateVenda::class)
        ->assertSee($a->paciente()->first()->nome)
        ->fillForm(['forma_pagamento_id' => forma()->id])->call('create')->assertHasNoFormErrors();

    expect(Venda::sole()->paciente_id)->toBe($a->paciente_id);
    // Sem atendimento, paciente excluído não recebe venda nova.
    expect(fn () => vender($this->user, 100, ['paciente_id' => $a->paciente_id]))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('cobra mesmo com o procedimento e o profissional desativados depois', function () {
    $this->actingAs($this->user);
    $prof = criarUsuario($this->conta, PapelUsuario::Profissional);
    $proc = \App\Domain\Procedimentos\Models\Procedimento::create(['nome' => 'Antigo', 'preco' => '100.00']);
    $a = ($this->agendar)('realizado');
    $a->update(['procedimento_id' => $proc->id, 'profissional_id' => $prof->id]);
    $proc->update(['ativo' => false]);
    $prof->update(['ativo' => false]);

    Livewire::withQueryParams(['atendimento' => $a->id])->test(CreateVenda::class)
        ->fillForm(['forma_pagamento_id' => forma()->id])->call('create')->assertHasNoFormErrors();

    expect(Venda::sole()->itens[0]->only(['procedimento_id', 'profissional_id']))->toBe(['procedimento_id' => $proc->id, 'profissional_id' => $prof->id]);
});
