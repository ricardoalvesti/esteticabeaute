<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\Models\Parcela;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\SituacaoParcela;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Filament\Clinica\Resources\Financeiro\Pages\CreateVenda;
use App\Filament\Clinica\Resources\Financeiro\Pages\ListParcelas;
use App\Filament\Clinica\Resources\Financeiro\Pages\ListVendas;
use App\Filament\Clinica\Resources\Financeiro\Pages\ViewVenda;
use App\Filament\Clinica\Resources\Financeiro\RelationManagers\ParcelasRelationManager;
use App\Filament\Clinica\Resources\Financeiro\RelationManagers\RecebimentosRelationManager;
use App\Filament\Clinica\Resources\Pacientes\Pages\ViewPaciente;
use App\Filament\Clinica\Resources\Pacientes\RelationManagers\VendasRelationManager;
use App\Support\Fuso;
use Filament\Facades\Filament;
use Livewire\Livewire;

require_once __DIR__.'/../FinanceiroSupport.php';

beforeEach(function () {
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->atendimento = function (): Atendimento {
        $paciente = Paciente::create(['nome' => 'Marina Fictícia']);
        $proc = Procedimento::create(['nome' => 'Limpeza de pele', 'preco' => '1180.50', 'custo' => '47.11']);

        return Atendimento::create(['paciente_id' => $paciente->id, 'procedimento_id' => $proc->id, 'profissional_id' => $this->user->id, 'data_hora' => Fuso::agora(), 'status' => 'realizado']);
    };
});

it('administrador e recepção entram; profissional não', function (PapelUsuario $papel, int $status) {
    $u = criarUsuario($this->conta, $papel);

    foreach (['/vendas', '/vendas/nova', '/a-receber'] as $url) {
        $this->actingAs($u)->get($url)->assertStatus($status);
    }
})->with([[PapelUsuario::Admin, 200], [PapelUsuario::Recepcao, 200], [PapelUsuario::Profissional, 403]]);

it('cobrar um atendimento já vem preenchido: só escolher a forma', function () {
    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Recepcao));
    $a = ($this->atendimento)();

    $tela = Livewire::withQueryParams(['atendimento' => $a->id])->test(CreateVenda::class)
        ->assertSee('R$ 1.180,50')
        ->fillForm(['forma_pagamento_id' => forma()->id])
        ->call('create')->assertHasNoFormErrors();

    $v = Venda::sole();
    expect($v->atendimento_id)->toBe($a->id)->and($v->paciente_id)->toBe($a->paciente_id)->and($v->total)->toBe('1180.50')
        ->and($v->itens[0]->descricao)->toBe('Limpeza de pele')->and($v->itens[0]->profissional_id)->toBe($this->user->id)
        ->and($v->quitada())->toBeTrue();

    $tela->call('create');
    expect(Venda::count())->toBe(1);
});

it('vende a partir do paciente, com sinal e desconto', function () {
    $this->actingAs($this->user);
    $p = Paciente::create(['nome' => 'Bia Fictícia']);
    $proc = Procedimento::create(['nome' => 'Avaliação', 'preco' => '300.00']);

    Livewire::withQueryParams(['paciente' => $p->id])->test(CreateVenda::class)
        ->fillForm([
            'itens' => [['tipo' => 'procedimento', 'cadastro_id' => $proc->id, 'quantidade' => 2, 'preco' => '1.000,00']],
            'desconto' => '100,00', 'condicao' => 'sinal', 'forma_pagamento_id' => forma('Dinheiro')->id, 'sinal' => '900,00', 'vezes' => 2,
        ])
        ->call('create')->assertHasNoFormErrors();

    expect(Venda::sole()->parcelas->pluck('valor')->all())->toBe(['900.00', '500.00', '500.00']);
});

it('escolher o item traz o preço do cadastro', function () {
    $this->actingAs($this->user);
    $proc = Procedimento::create(['nome' => 'Avaliação', 'preco' => '1300.00']);
    $tela = Livewire::test(CreateVenda::class);
    $chave = array_key_first($tela->get('data.itens'));

    $tela->set("data.itens.{$chave}.cadastro_id", $proc->id)->assertSet("data.itens.{$chave}.preco", '1.300,00')->assertSee('R$ 1.300,00');
});

it('ignora atendimento de outra clínica no endereço', function () {
    $outra = criarConta('Outra');
    $alheio = comoConta($outra, fn () => ($this->atendimento)());
    $this->actingAs($this->user);

    Livewire::withQueryParams(['atendimento' => $alheio->id])->test(CreateVenda::class)
        ->assertOk()->assertSet('atendimentoId', null)->assertSet('data.paciente_id', null)->assertDontSee('Marina Fictícia');
});

it('abre a venda existente quando o atendimento já foi cobrado', function () {
    $this->actingAs($this->user);
    $a = ($this->atendimento)();
    $v = vender($this->user, 100, ['paciente_id' => $a->paciente_id, 'atendimento_id' => $a->id]);

    Livewire::withQueryParams(['atendimento' => $a->id])->test(CreateVenda::class)->assertRedirect(ViewVenda::getUrl(['record' => $v->id]));
});

it('regra não atendida vira aviso e nada é gravado', function () {
    $this->actingAs($this->user);
    $a = ($this->atendimento)();

    Livewire::withQueryParams(['atendimento' => $a->id])->test(CreateVenda::class)
        ->fillForm(['forma_pagamento_id' => forma()->id, 'desconto' => '2.000,00'])
        ->call('create')->assertNotified('O desconto não pode ser maior que o total.');

    expect(Venda::count())->toBe(0);
});

it('recebe pela lista com os valores já preenchidos', function () {
    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Recepcao));
    $v = vender($this->user, 123456, ['condicao' => 'depois']);

    Livewire::test(ListParcelas::class)
        ->assertCanSeeTableRecords($v->parcelas)
        ->callTableAction('receber', $v->parcelas[0])->assertHasNoTableActionErrors();

    expect(Parcela::sole()->situacao())->toBe(SituacaoParcela::Paga)->and($v->fresh()->recebimentos[0]->forma->nome)->toBe('Pix');
});

it('receber mais que o saldo avisa', function () {
    $this->actingAs($this->user);
    $v = vender($this->user, 10000, ['condicao' => 'depois']);

    Livewire::test(ListParcelas::class)->callTableAction('receber', $v->parcelas[0], ['valor' => '100,01'])
        ->assertNotified('O valor é maior que o saldo da parcela.');
    expect(Parcela::sole()->saldo())->toBe(10000);
});

it('a recepção não estorna, não cancela e não vê custo', function () {
    $v = vender($this->user, 18000);
    $v->itens[0]->update(['custo_unitario' => '47.11']);
    $props = ['ownerRecord' => $v, 'pageClass' => ViewVenda::class];

    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Recepcao));
    Livewire::test(ViewVenda::class, ['record' => $v->id])->assertActionHidden('cancelar')->assertDontSee('47,11');
    Livewire::test(RecebimentosRelationManager::class, $props)->assertTableActionHidden('estornar', $v->recebimentos[0]);

    $this->actingAs($this->user);
    Livewire::test(ViewVenda::class, ['record' => $v->id])->assertActionVisible('cancelar')->assertSee('47,11');
    Livewire::test(RecebimentosRelationManager::class, $props)
        ->callTableAction('estornar', $v->recebimentos[0], ['motivo' => ''])->assertHasTableActionErrors(['motivo' => 'required']);
    Livewire::test(RecebimentosRelationManager::class, $props)
        ->callTableAction('estornar', $v->recebimentos[0], ['motivo' => 'Valor errado']);
    Livewire::test(ViewVenda::class, ['record' => $v->id])->callAction('cancelar', ['motivo' => 'Engano']);

    expect($v->fresh()->cancelada_em)->not->toBeNull();
});

it('abre a venda com itens, parcelas e recebimentos', function () {
    $v = vender($this->user, 18000, ['condicao' => 'sinal', 'sinal' => 8000]);

    $this->actingAs($this->user)->get(ViewVenda::getUrl(['record' => $v->id]))->assertOk()->assertSee('Marina Fictícia')->assertSee('Falta R$ 100,00');
    Livewire::test(ParcelasRelationManager::class, ['ownerRecord' => $v, 'pageClass' => ViewVenda::class])->assertCanSeeTableRecords($v->parcelas);
});

it('as listas não têm editar nem excluir e separam as abas', function () {
    $this->actingAs($this->user);
    $paga = vender($this->user);
    $aberta = vender($this->user, 100, ['condicao' => 'depois', 'primeiro_vencimento' => Fuso::hoje()->subDays(3)]);

    Livewire::test(ListVendas::class)->assertTableActionDoesNotExist('edit')->assertTableActionDoesNotExist('delete')
        ->set('activeTab', 'aberto')->assertCanSeeTableRecords([$aberta])->assertCanNotSeeTableRecords([$paga]);
    Livewire::test(ListParcelas::class)->set('activeTab', 'atrasadas')->assertCanSeeTableRecords($aberta->parcelas)
        ->set('activeTab', 'semana')->assertCanNotSeeTableRecords($aberta->parcelas);
});

it('o paciente tem a aba Financeiro para quem vende', function () {
    $v = vender($this->user, 10000, ['condicao' => 'depois']);

    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Recepcao));
    expect(VendasRelationManager::canViewForRecord($v->paciente, ViewPaciente::class))->toBeTrue()
        ->and(VendasRelationManager::getBadge($v->paciente, ViewPaciente::class))->toBe('R$ 100,00');
    Livewire::test(VendasRelationManager::class, ['ownerRecord' => $v->paciente, 'pageClass' => ViewPaciente::class])->assertCanSeeTableRecords([$v]);

    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Profissional));
    expect(VendasRelationManager::canViewForRecord($v->paciente, ViewPaciente::class))->toBeFalse();
});
