<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Estoque\CompraFluxo;
use App\Domain\Estoque\Models\Compra;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Produtos\Models\Produto;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

require_once __DIR__.'/../EstoqueSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->produto = Produto::create(['descricao' => 'Creme', 'unidade' => 'un', 'preco' => '120.00', 'custo' => '30.00']);
});

it('guarda o que foi pago e atualiza o custo do produto', function () {
    $c = comprar($this->user, $this->produto, ['quantidade' => 3, 'custo' => 4550, 'lote' => ' L1 ', 'validade' => Carbon::parse('2027-08-31')], ['nota_numero' => '123']);

    expect($c->total)->toBe('136.50')->and($c->criada_por)->toBe($this->user->id)
        ->and($c->itens->sole())->descricao->toBe('Creme')->total->toBe('136.50')->lote->toBe('L1')->custo_anterior->toBe('30.00')
        ->and($this->produto->fresh()->custo)->toBe('45.50');
});

it('nota antiga lançada depois não troca o custo mais novo', function () {
    comprar($this->user, $this->produto, ['custo' => 5000]);
    comprar($this->user, $this->produto, ['custo' => 2000], ['data' => Carbon::parse('2026-11-01')]);

    expect($this->produto->fresh()->custo)->toBe('50.00');
});

it('dois toques em Salvar gravam uma compra só', function () {
    $chave = (string) Str::uuid();
    comprar($this->user, $this->produto, [], ['chave' => $chave]);
    comprar($this->user, $this->produto, [], ['chave' => $chave]);

    expect(Compra::count())->toBe(1);
});

it('recusa compra errada', function (Closure $dados, string $erro) {
    expect(fn () => comprar($this->user, $this->produto, ...$dados()))->toThrow(VendaInvalida::class, $erro)
        ->and(Compra::count())->toBe(0);
})->with([
    'sem item' => [fn () => [[], ['itens' => []]], 'Adicione pelo menos um produto'],
    'quantidade zero' => [fn () => [['quantidade' => 0], []], 'Confira a quantidade'],
    'custo negativo' => [fn () => [['custo' => -1], []], 'Confira a quantidade'],
    'data no futuro' => [fn () => [[], ['data' => Fuso::hoje()->addDay()]], 'não pode ser no futuro'],
]);

it('cancelar volta o custo anterior e guarda o motivo', function () {
    $antiga = comprar($this->user, $this->produto, ['custo' => 5000], ['data' => Carbon::parse('2026-12-01')]);
    $nova = comprar($this->user, $this->produto, ['custo' => 9000]);

    CompraFluxo::cancelar($nova, $this->user, 'Digitei errado');
    expect($this->produto->fresh()->custo)->toBe('50.00')->and($nova->fresh())->motivo_cancelamento->toBe('Digitei errado')->cancelada_por->toBe($this->user->id);

    CompraFluxo::cancelar($antiga, $this->user, 'Outra');
    expect($this->produto->fresh()->custo)->toBe('30.00')
        ->and(fn () => CompraFluxo::cancelar($antiga, $this->user, 'De novo'))->toThrow(VendaInvalida::class, 'já foi cancelada');
});

it('cancelar não mexe no custo que alguém ajustou depois', function () {
    $c = comprar($this->user, $this->produto, ['custo' => 5000]);
    $this->produto->fresh()->update(['custo' => '52.00']);
    CompraFluxo::cancelar($c, $this->user, 'Erro');

    expect($this->produto->fresh()->custo)->toBe('52.00');
});

it('a venda guarda de qual compra veio o custo, com ou sem controle de estoque', function () {
    $c = comprar($this->user, $this->produto, ['custo' => 5000]);
    $v = vender($this->user, 0, ['itens' => [['tipo' => 'produto', 'id' => $this->produto->id, 'quantidade' => 1, 'preco' => 12000]]]);

    expect($v->itens->sole()->compraItem->compra_id)->toBe($c->id)->and($v->itens->sole()->custo_unitario)->toBe('50.00');
});

it('cancelar duas compras fora de ordem volta ao custo de antes delas', function () {
    $p = Produto::create(['descricao' => 'Creme X', 'unidade' => 'un', 'custo' => '30.00']);
    $errada = comprar($this->user, $p, ['custo' => 800000]);
    $certa = comprar($this->user, $p, ['custo' => 85000]);
    CompraFluxo::cancelar($errada, $this->user, 'Valor errado');
    expect($p->fresh()->custo)->toBe('850.00');

    CompraFluxo::cancelar($certa, $this->user, 'Devolvida');
    expect($p->fresh()->custo)->toBe('30.00');
});
