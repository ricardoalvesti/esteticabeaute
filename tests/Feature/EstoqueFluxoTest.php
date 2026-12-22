<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Estoque\CompraFluxo;
use App\Domain\Estoque\EstoqueFluxo;
use App\Domain\Estoque\Models\EstoqueLote;
use App\Domain\Estoque\Models\EstoqueMovimento;
use App\Domain\Estoque\TipoMovimento;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Produtos\Models\Produto;
use App\Support\Fuso;
use Illuminate\Support\Carbon;

require_once __DIR__.'/../EstoqueSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);
    ligarEstoque();
    $this->p = produtoControlado();
    $this->sair = fn (int $u, ?string $lote = null, ?Carbon $dia = null) => EstoqueFluxo::sair($this->p, $u * 100, $dia ?? Fuso::hoje(), TipoMovimento::Aplicacao, $this->user, lote: $lote);
    $this->lotes = fn () => EstoqueLote::orderBy('id')->get()->map(fn ($l) => $l->saldo() / 100)->all();
    $this->saldo = fn () => EstoqueFluxo::saldo($this->p) / 100;
    $this->venderProduto = fn (Produto $p, int $qtd = 1, array $dados = []) => vender($this->user, 0, $dados + ['itens' => [['tipo' => 'produto', 'id' => $p->id, 'quantidade' => $qtd, 'preco' => 12000]]]);
});

it('2 frascos de 100 U entram como 200 U, com o custo', function () {
    comprar($this->user, $this->p, ['quantidade' => 2, 'lote' => 'A1']);

    expect(($this->saldo)())->toBe(200)->and(EstoqueLote::sole())->lote->toBe('A1')->custo_total->toBe('1600.00');
});

it('sai primeiro o que vence antes; sem validade fica por último', function () {
    comprar($this->user, $this->p, ['lote' => 'SEM']);
    comprar($this->user, $this->p, ['lote' => 'LONGE', 'validade' => Carbon::parse('2027-12-31')]);
    comprar($this->user, $this->p, ['lote' => 'PERTO', 'validade' => Carbon::parse('2027-01-31')]);

    ($this->sair)(150);

    expect(($this->lotes)())->toBe([100, 50, 0]);
});

it('lote vencido na data não sai sozinho, mas sai se foi o informado', function () {
    comprar($this->user, $this->p, ['lote' => 'V', 'validade' => Carbon::parse('2026-12-20')]);
    ($this->sair)(10);
    expect(($this->lotes)())->toBe([100])->and(($this->saldo)())->toBe(90);

    ($this->sair)(5, ' v ');
    expect(($this->lotes)())->toBe([95]);

    // No último dia da validade ainda vale.
    ($this->sair)(20, null, Carbon::parse('2026-12-20'));
    expect(($this->lotes)())->toBe([75]);
});

it('o custo da saída é proporcional ao do lote', function () {
    comprar($this->user, $this->p, ['custo' => 80000]);

    expect(($this->sair)(40)->sole())->custo->toBe('320.00')->quantidade->toBe('-40.00');
});

it('sem saldo não bloqueia: fica negativo, e a compra registrada depois cobre', function () {
    ($this->sair)(30);
    ($this->sair)(90);
    expect(($this->saldo)())->toBe(-120)->and(EstoqueMovimento::whereNotNull('custo')->count())->toBe(0);

    comprar($this->user, $this->p, ['custo' => 80000]);

    expect(($this->saldo)())->toBe(-20)->and(($this->lotes)())->toBe([0])
        ->and(EstoqueMovimento::where('quantidade', '<', 0)->sum('quantidade'))->toEqual(-120)
        ->and(EstoqueMovimento::where('quantidade', '<', 0)->sum('custo'))->toEqual(800);
});

it('compra errada já usada pode ser cancelada: o uso passa para outro lote', function () {
    $errada = comprar($this->user, $this->p, ['quantidade' => 1, 'validade' => Carbon::parse('2027-01-31')]);
    ($this->sair)(40);
    comprar($this->user, $this->p, ['custo' => 50000, 'validade' => Carbon::parse('2027-06-30')]);

    CompraFluxo::cancelar($errada, $this->user, 'Duplicada');

    expect(($this->saldo)())->toBe(60)->and(($this->lotes)())->toBe([0, 60])
        ->and(EstoqueMovimento::where('quantidade', '<', 0)->sole()->custo)->toBe('200.00');
});

it('vender dá baixa por embalagem e cancelar devolve', function () {
    comprar($this->user, $this->p, ['quantidade' => 3]);
    $v = ($this->venderProduto)($this->p, 2, ['condicao' => 'depois', 'forma_pagamento_id' => null]);
    expect(($this->saldo)())->toBe(100);

    VendaFluxo::cancelar($v, $this->user, 'Desistiu');

    expect(($this->saldo)())->toBe(300)->and(EstoqueMovimento::whereNotNull('estornado_em')->sole()->motivo_estorno)->toBe('Venda cancelada');
});

it('não conta o que está desligado ou é anterior ao controle', function (Closure $preparar) {
    $preparar->call($this);
    comprar($this->user, $this->p);
    ($this->venderProduto)($this->p, 1, ['data' => Carbon::parse('2026-12-10')]);

    expect(EstoqueMovimento::count())->toBe(0);
})->with([
    'clínica desligada' => [fn () => Conta::find($this->conta->id)->update(['controla_estoque' => false])],
    'produto fora do controle' => [fn () => $this->p->update(['controla_estoque_desde' => null])],
]);

it('venda e compra de antes do início do controle não mexem no saldo', function () {
    $this->p->update(['controla_estoque_desde' => '2026-12-15 12:00']);
    comprar($this->user, $this->p, [], ['data' => Carbon::parse('2026-12-14')]);
    ($this->venderProduto)($this->p, 1, ['data' => Carbon::parse('2026-12-14')]);
    expect(($this->saldo)())->toBe(0);

    comprar($this->user, $this->p, [], ['data' => Carbon::parse('2026-12-15')]);
    expect(($this->saldo)())->toBe(100);
});

it('contar acerta o saldo para cima e para baixo', function () {
    $this->p->update(['custo' => '800.00']);
    EstoqueFluxo::contar($this->p, 25000, $this->user, 'INI', Carbon::parse('2027-05-31'));
    expect(($this->saldo)())->toBe(250)->and(EstoqueLote::sole())->lote->toBe('INI')->custo_total->toBe('2000.00');

    EstoqueFluxo::contar($this->p, 18000, $this->user);
    expect(($this->saldo)())->toBe(180)->and(EstoqueLote::count())->toBe(1);

    EstoqueFluxo::contar($this->p, 18000, $this->user);
    expect(EstoqueMovimento::count())->toBe(2)
        ->and(fn () => EstoqueFluxo::contar($this->p, -1, $this->user))->toThrow(VendaInvalida::class);
});

it('contar com saldo negativo deixa os lotes iguais ao contado', function () {
    ($this->sair)(30);
    EstoqueFluxo::contar($this->p, 5000, $this->user);

    expect(($this->saldo)())->toBe(50)->and(($this->lotes)())->toBe([50]);
});

it('contar a menos tira também do lote vencido', function () {
    comprar($this->user, $this->p, ['validade' => Carbon::parse('2026-12-01')]);
    EstoqueFluxo::contar($this->p, 0, $this->user);

    expect(($this->lotes)())->toBe([0]);
});

it('descarta de um lote, até o que ele tem', function () {
    comprar($this->user, $this->p);
    $lote = EstoqueLote::sole();
    EstoqueFluxo::descartar($lote, 10000, $this->user, 'Vencido');

    expect(($this->saldo)())->toBe(0)->and(EstoqueMovimento::latest('id')->first())->motivo->toBe('Vencido')->tipo->toBe(TipoMovimento::Descarte)
        ->and(fn () => EstoqueFluxo::descartar($lote, 100, $this->user, 'De novo'))->toThrow(VendaInvalida::class, 'Este lote não tem');
});

it('item un vale 1 e o conteúdo em branco também', function () {
    $creme = Produto::create(['descricao' => 'Creme', 'unidade' => 'un', 'controla_estoque_desde' => '2026-01-01']);
    comprar($this->user, $creme, ['quantidade' => 5]);

    expect(EstoqueFluxo::saldo($creme))->toBe(500);
});

it('contar zero esvazia também o lote vencido que ficou para trás', function () {
    $p = produtoControlado();
    comprar($this->user, $p, ['validade' => Carbon::parse('2026-12-01')], ['data' => Carbon::parse('2026-11-01')]);
    EstoqueFluxo::sair($p, 2000, Fuso::hoje(), TipoMovimento::Aplicacao, $this->user);
    expect(EstoqueMovimento::whereNull('estoque_lote_id')->count())->toBe(1);

    EstoqueFluxo::contar($p, 0, $this->user);
    expect(EstoqueFluxo::saldo($p))->toBe(0)->and(EstoqueLote::comSaldo()->count())->toBe(0);
});

it('cancelar e relançar a compra mantém o descarte no lote', function () {
    $p = produtoControlado();
    $lote = ['lote' => 'V1', 'validade' => Carbon::parse('2026-12-01')];
    $compra = comprar($this->user, $p, $lote, ['data' => Carbon::parse('2026-11-01')]);
    EstoqueFluxo::descartar(EstoqueLote::where('produto_id', $p->id)->sole(), 10000, $this->user, 'Vencido');

    CompraFluxo::cancelar($compra, $this->user, 'Preço errado');
    comprar($this->user, $p, $lote, ['data' => Carbon::parse('2026-11-01')]);
    expect(EstoqueFluxo::saldo($p))->toBe(0)->and(EstoqueLote::where('produto_id', $p->id)->comSaldo()->count())->toBe(0);
});

it('sem saber quanto vem no frasco, a contagem não inventa custo', function () {
    $p = produtoControlado(['conteudo' => null, 'custo' => '800.00']);
    EstoqueFluxo::contar($p, 16000, $this->user);

    expect(EstoqueLote::where('produto_id', $p->id)->sole()->custo_total)->toBeNull();
});
