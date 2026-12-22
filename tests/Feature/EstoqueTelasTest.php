<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Estoque\EstoqueFluxo;
use App\Domain\Estoque\Models\Compra;
use App\Domain\Estoque\Models\EstoqueLote;
use App\Domain\Estoque\Models\Fornecedor;
use App\Domain\Estoque\TipoMovimento;
use App\Domain\Planos\Models\Plano;
use App\Domain\Produtos\Models\Produto;
use App\Filament\Clinica\Resources\Estoque\Pages\CreateCompra;
use App\Filament\Clinica\Resources\Estoque\Pages\ListEstoque;
use App\Filament\Clinica\Resources\Estoque\Pages\ViewCompra;
use App\Support\Fuso;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

require_once __DIR__.'/../EstoqueSupport.php';
require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->actingAs($this->user);
    $this->entrar = function (PapelUsuario $papel) {
        $this->actingAs($u = criarUsuario($this->conta, $papel));

        return $u;
    };
});

it('compra pela tela, com fornecedor criado na hora', function () {
    ligarEstoque();
    $p = produtoControlado(['conteudo' => null]);
    $tela = Livewire::test(CreateCompra::class)->callFormComponentAction('fornecedor_id', 'createOption', data: ['nome' => 'Distribuidora Nova']);
    $linha = 'data.itens.'.array_key_first($tela->get('data.itens'));
    $tela->set("$linha.produto_id", $p->id)->set("$linha.quantidade", 2)->set("$linha.custo", '800,00')->set("$linha.lote", 'A1')->set("$linha.validade", '2027-08-31')
        ->call('create')->assertHasFormErrors([str_replace('data.', '', $linha).'.conteudo' => 'required']);
    $tela->set("$linha.conteudo", 100)->call('create')->assertHasNoFormErrors();

    expect(Compra::sole())->total->toBe('1600.00')->and(Compra::sole()->fornecedor->nome)->toBe('Distribuidora Nova')
        ->and(EstoqueFluxo::saldo($p))->toBe(20000)->and($p->fresh())->custo->toBe('800.00')->conteudo->toBe('100.00');
});

it('cancela a compra pela tela', function () {
    $c = comprar($this->user, Produto::create(['descricao' => 'Creme', 'unidade' => 'un']));
    Livewire::test(ViewCompra::class, ['record' => $c->id])->callAction('cancelar', ['motivo' => 'Duplicada'])->assertHasNoActionErrors();
    Livewire::test(ViewCompra::class, ['record' => $c->id])->assertActionHidden('cancelar')->assertSee('Duplicada');

    expect($c->fresh()->motivo_cancelamento)->toBe('Duplicada');
});

it('compras e fornecedores são só do administrador; o estoque aparece para todos quando ligado', function (PapelUsuario $papel, int $compras, int $desligado, int $ligado) {
    ($this->entrar)($papel);
    $this->get('/compras')->assertStatus($compras);
    $this->get('/compras/nova')->assertStatus($compras);
    $this->get('/fornecedores')->assertStatus($compras);
    $this->get('/estoque')->assertStatus($desligado);
    ligarEstoque();
    auth()->user()->unsetRelation('conta');
    $this->get('/estoque')->assertStatus($ligado);
})->with([[PapelUsuario::Admin, 200, 200, 200], [PapelUsuario::Profissional, 403, 403, 200], [PapelUsuario::Recepcao, 403, 403, 200]]);

it('plano sem financeiro não abre compras nem estoque', function () {
    ligarEstoque();
    $this->conta->update(['plano_id' => Plano::create(['nome' => 'Sem', 'preco_mensal' => 0, 'modulo_financeiro' => false])->id]);
    $this->actingAs($this->user->fresh());

    $this->get('/compras')->assertForbidden();
    $this->get('/estoque')->assertForbidden();
});

it('liga o controle e escolhe os produtos numa tela só', function () {
    [$a, $b] = [Produto::create(['descricao' => 'A', 'unidade' => 'U']), Produto::create(['descricao' => 'B', 'unidade' => 'mL'])];
    Livewire::test(ListEstoque::class)->callAction('configurar', ['ligado' => true, 'produtos' => [$a->id]])->assertHasNoActionErrors();
    expect(Conta::find($this->conta->id)->controla_estoque)->toBeTrue()->and($a->fresh()->controla_estoque_desde->toDateString())->toBe('2026-12-21')->and($b->fresh()->controla_estoque_desde)->toBeNull();

    $this->travel(3)->days();
    Livewire::test(ListEstoque::class)->callAction('configurar', ['ligado' => true, 'produtos' => [$a->id, $b->id]]);
    expect($a->fresh()->controla_estoque_desde->toDateString())->toBe('2026-12-21')->and($b->fresh()->controla_estoque_desde->toDateString())->toBe('2026-12-24');
});

it('mostra saldo, validade e abas; o valor só o administrador vê', function () {
    ligarEstoque();
    [$cheio, $baixo, $vence] = [produtoControlado(['descricao' => 'Cheio']), produtoControlado(['descricao' => 'Baixo', 'estoque_minimo' => 150]), produtoControlado(['descricao' => 'Vence'])];
    comprar($this->user, $cheio, ['quantidade' => 2, 'custo' => 77700]);
    comprar($this->user, $baixo);
    comprar($this->user, $vence, ['validade' => Carbon::parse('2027-01-10')]);
    EstoqueFluxo::sair($cheio, 5000, Fuso::hoje(), TipoMovimento::Aplicacao, $this->user);

    Livewire::test(ListEstoque::class)->assertCanSeeTableRecords([$cheio, $baixo, $vence])->assertSee('150 U')->assertSee('10/01/2027')->assertSee('1.165,50')
        ->set('activeTab', 'baixo')->assertCanSeeTableRecords([$baixo])->assertCanNotSeeTableRecords([$cheio, $vence])
        ->set('activeTab', 'vencendo')->assertCanSeeTableRecords([$vence])->assertCanNotSeeTableRecords([$cheio, $baixo]);

    ($this->entrar)(PapelUsuario::Profissional);
    Livewire::test(ListEstoque::class)->assertSee('150 U')->assertDontSee('1.165,50')->assertActionHidden('configurar');
});

it('profissional conta e descarta; recepção só consulta', function () {
    ligarEstoque();
    $p = produtoControlado();
    ($this->entrar)(PapelUsuario::Profissional);
    Livewire::test(ListEstoque::class)->callTableAction('contar', $p, ['quantidade' => 250.5, 'lote' => 'INI'])->assertHasNoTableActionErrors();
    expect(EstoqueFluxo::saldo($p))->toBe(25050);

    Livewire::test(ListEstoque::class)->callTableAction('descartar', $p, ['lote_id' => EstoqueLote::sole()->id, 'quantidade' => 300, 'motivo' => 'Vencido'])->assertNotified('Este lote não tem essa quantidade.');
    Livewire::test(ListEstoque::class)->callTableAction('descartar', $p, ['lote_id' => EstoqueLote::sole()->id, 'quantidade' => 50.5, 'motivo' => 'Caiu'])->assertHasNoTableActionErrors();
    expect(EstoqueFluxo::saldo($p))->toBe(20000);

    ($this->entrar)(PapelUsuario::Recepcao);
    Livewire::test(ListEstoque::class)->assertTableActionHidden('contar', $p)->assertTableActionHidden('descartar', $p)
        ->mountTableAction('movimentos', $p)->assertMountedActionModalSee(['Contagem', 'Descarte', 'Caiu']);
});

it('contar pede quanto vem no frasco quando o cadastro não diz', function () {
    ligarEstoque();
    $p = produtoControlado(['conteudo' => null, 'custo' => '800.00']);
    Livewire::test(ListEstoque::class)->callTableAction('contar', $p, ['quantidade' => 160])->assertHasTableActionErrors(['conteudo' => 'required']);
    Livewire::test(ListEstoque::class)->callTableAction('contar', $p, ['quantidade' => 160, 'conteudo' => 100])->assertHasNoTableActionErrors();

    expect($p->fresh()->conteudo)->toBe('100.00')->and(EstoqueLote::sole()->custo_total)->toBe('1280.00');
});

it('avisa que a compra anterior ao controle não entrou no estoque', function () {
    ligarEstoque();
    $p = produtoControlado(['descricao' => 'Toxina X', 'controla_estoque_desde' => '2026-12-20 12:00']);
    $tela = Livewire::test(CreateCompra::class)->fillForm(['fornecedor_id' => Fornecedor::create(['nome' => 'F'])->id, 'data' => '2026-12-01']);
    $linha = 'data.itens.'.array_key_first($tela->get('data.itens'));
    $tela->set("$linha.produto_id", $p->id)->set("$linha.custo", '800,00')->call('create')->assertHasNoFormErrors();

    expect(ultimoAviso()['body'])->toContain('Toxina X não entrou no estoque')->and(EstoqueFluxo::saldo($p))->toBe(0);
});
