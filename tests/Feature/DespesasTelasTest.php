<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Estoque\Models\Fornecedor;
use App\Domain\Financeiro\DespesaFluxo;
use App\Domain\Financeiro\Models\CategoriaDespesa;
use App\Domain\Financeiro\Models\Despesa;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Planos\Models\Plano;
use App\Domain\Produtos\Models\Produto;
use App\Filament\Clinica\Pages\ResultadoFinanceiro;
use App\Filament\Clinica\Resources\Estoque\Pages\CreateCompra;
use App\Filament\Clinica\Resources\Estoque\Pages\ViewCompra;
use App\Filament\Clinica\Resources\Financeiro\Pages\CreateDespesa;
use App\Filament\Clinica\Resources\Financeiro\Pages\ListDespesas;
use App\Filament\Clinica\Widgets\RetornosParaCombinar;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

require_once __DIR__.'/../DespesaSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->actingAs($this->user);
});

it('lança pela tela, já paga, repetindo', function () {
    Livewire::test(CreateDespesa::class)->fillForm([
        'descricao' => 'Internet', 'categoria_id' => categoria('Internet e telefone')->id, 'valor' => '99,90',
        'vencimento' => '2026-12-21', 'ja_paga' => true, 'forma_pagamento_id' => forma()->id, 'vezes' => 12,
    ])->call('create')->assertHasNoFormErrors();

    expect(Despesa::count())->toBe(12)->and(Despesa::whereNotNull('pago_em')->sole())->valor_pago->toBe('99.90');
});

it('cria a categoria na hora', function () {
    Livewire::test(CreateDespesa::class)->callFormComponentAction('categoria_id', 'createOption', data: ['nome' => 'Lavanderia']);

    expect(CategoriaDespesa::where('nome', 'Lavanderia')->exists())->toBeTrue();
});

it('paga, estorna e cancela pela lista, separada em abas', function () {
    $atrasada = lancar($this->user, ['vencimento' => Carbon::parse('2026-12-01')]);
    $depois = lancar($this->user, ['vencimento' => Carbon::parse('2027-02-01'), 'vezes' => 2]);

    Livewire::test(ListDespesas::class)->assertCanSeeTableRecords([$atrasada, $depois])
        ->set('activeTab', 'atrasadas')->assertCanSeeTableRecords([$atrasada])->assertCanNotSeeTableRecords([$depois])
        ->callTableAction('pagar', $atrasada, ['valor' => '105,00', 'data' => '2026-12-21'])->assertHasNoTableActionErrors();
    expect($atrasada->fresh()->valor_pago)->toBe('105.00');

    Livewire::test(ListDespesas::class)->set('activeTab', 'pagas')->assertCanSeeTableRecords([$atrasada])
        ->callTableAction('estornar', $atrasada, ['motivo' => 'Engano'])->assertHasNoTableActionErrors();
    Livewire::test(ListDespesas::class)->callTableAction('cancelar', $depois, ['motivo' => 'Fim', 'proximas' => true])->assertHasNoTableActionErrors();

    expect($atrasada->fresh()->pago_em)->toBeNull()->and(Despesa::whereNotNull('cancelada_em')->count())->toBe(2);
});

it('compra a prazo pela tela mostra as contas na compra', function () {
    $p = Produto::create(['descricao' => 'Creme', 'unidade' => 'un']);
    $tela = Livewire::test(CreateCompra::class)->fillForm(['fornecedor_id' => Fornecedor::create(['nome' => 'F'])->id, 'pago' => 0, 'vezes' => 2, 'primeiro_vencimento' => '2027-01-15']);
    $linha = 'data.itens.'.array_key_first($tela->get('data.itens'));
    $tela->set("$linha.produto_id", $p->id)->set("$linha.custo", '100,00')->call('create')->assertHasNoFormErrors();

    expect(Despesa::count())->toBe(2)->and(Despesa::whereNotNull('pago_em')->count())->toBe(0);
    Livewire::test(ViewCompra::class, ['record' => Despesa::first()->compra_id])->assertSee('15/01/2027')->assertSee('15/02/2027');
});

it('só o administrador abre contas, categorias e resultado', function (PapelUsuario $papel, int $status) {
    $this->actingAs(criarUsuario($this->conta, $papel));

    foreach (['/a-pagar', '/a-pagar/nova', '/categorias-de-despesa', '/resultado'] as $url) {
        $this->get($url)->assertStatus($status);
    }
})->with([[PapelUsuario::Admin, 200], [PapelUsuario::Recepcao, 403], [PapelUsuario::Profissional, 403]]);

it('plano sem financeiro não abre resultado', function () {
    $this->conta->update(['plano_id' => Plano::create(['nome' => 'Sem', 'preco_mensal' => 0, 'modulo_financeiro' => false])->id]);
    $this->actingAs($this->user->fresh());

    $this->get('/resultado')->assertForbidden();
    $this->get('/a-pagar')->assertForbidden();
});

it('o resultado abre no mês atual, navega e baixa o CSV', function () {
    vender($this->user, 15000);
    lancar($this->user, ['pago' => ['em' => Carbon::parse('2026-12-02'), 'valor' => 4000, 'forma_id' => null]]);

    Livewire::test(ResultadoFinanceiro::class)->assertSee('dezembro de 2026')->assertSee('R$ 110,00')->assertSee('Aluguel')
        ->call('mes', -1)->assertSee('novembro de 2026')->assertDontSee('Aluguel')
        ->call('mes', 1)->callAction('csv')->assertFileDownloaded('resultado-2026-12-01-a-2026-12-31.csv');

    Livewire::test(ResultadoFinanceiro::class)->set('de', 'lixo')->assertOk();
});

it('o aviso de contas no Início é só do administrador', function () {
    lancar($this->user, ['vencimento' => Carbon::parse('2026-12-01')]);
    Livewire::test(RetornosParaCombinar::class)->assertSee('1 conta vencida');

    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Recepcao));
    Livewire::test(RetornosParaCombinar::class)->assertDontSee('conta vencida');
});

it('quem lançou ou pagou conta não é excluído da equipe', function () {
    $outro = criarUsuario($this->conta);
    lancar($outro);

    expect(Venda::temRegistroDe($outro))->toBeTrue();
});

it('a aba Pagas soma o que saiu, não o valor lançado, e a mais recente vem primeiro', function () {
    $antiga = lancar($this->user, ['descricao' => 'Antiga', 'pago' => ['em' => Carbon::parse('2026-12-01'), 'valor' => 10500, 'forma_id' => null]]);
    $nova = lancar($this->user, ['descricao' => 'Nova', 'vencimento' => Carbon::parse('2026-11-01'), 'pago' => ['em' => Carbon::parse('2026-12-20'), 'valor' => 10000, 'forma_id' => null]]);

    Livewire::test(ListDespesas::class)->assertTableColumnHidden('valor_pago')
        ->set('activeTab', 'pagas')->assertTableColumnVisible('valor_pago')->assertSee('R$ 205,00')
        ->assertCanSeeTableRecords([$nova, $antiga], inOrder: true);
});

it('cancelada continua à vista, com motivo, fornecedor e observação', function () {
    $f = Fornecedor::create(['nome' => 'Imobiliária Fictícia']);
    $d = lancar($this->user, ['fornecedor_id' => $f->id, 'observacoes' => 'Boleto renegociado']);
    DespesaFluxo::cancelar($d, $this->user, 'Lançada em dobro');

    $tela = Livewire::test(ListDespesas::class)->set('activeTab', 'canceladas')->assertCanSeeTableRecords([$d])
        ->assertSee('Imobiliária Fictícia')->mountTableAction('detalhes', $d);

    expect((string) $tela->instance()->getMountedAction()->getModalDescription())->toContain('Boleto renegociado')->toContain('Lançada em dobro');
});

it('data apagada no resultado fica no mês da outra', function () {
    Livewire::test(ResultadoFinanceiro::class)->set('de', '2026-10-01')->set('ate', '2026-10-31')->set('de', '')->assertSee('outubro de 2026');
});
