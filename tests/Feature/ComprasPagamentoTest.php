<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Estoque\CompraFluxo;
use App\Domain\Financeiro\DespesasDasCompras;
use App\Domain\Financeiro\Models\Despesa;
use App\Domain\Produtos\Models\Produto;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

require_once __DIR__.'/../DespesaSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->p = Produto::create(['descricao' => 'Creme', 'unidade' => 'un']);
});

it('sem dizer nada, a compra é uma conta já paga na data dela', function () {
    comprar($this->user, $this->p, ['custo' => 5000], ['data' => Carbon::parse('2026-12-01'), 'nota_numero' => '77']);
    $d = Despesa::sole();

    expect($d)->valor->toBe('50.00')->valor_pago->toBe('50.00')->pago_em->toDateString()->toBe('2026-12-01')
        ->and($d->categoria->sistema)->toBe('compras')->and($d->descricao)->toContain('Distribuidora Fictícia')->toContain('77');
});

it('a prazo divide sem perder centavo', function () {
    comprar($this->user, $this->p, ['custo' => 10000], ['pagamento' => ['pago' => false, 'vezes' => 3, 'primeiro_vencimento' => Carbon::parse('2027-01-10'), 'forma_id' => null]]);

    expect(Despesa::orderBy('parcela')->get()->map(fn ($d) => [$d->valor, $d->vencimento->toDateString(), $d->pago_em])->all())
        ->toBe([['33.34', '2027-01-10', null], ['33.33', '2027-02-10', null], ['33.33', '2027-03-10', null]]);
});

it('compra sem custo não gera conta', function () {
    comprar($this->user, $this->p, ['custo' => 0]);

    expect(Despesa::count())->toBe(0);
});

it('cancelar a compra cancela as contas, até as pagas, e salvar duas vezes gera uma', function () {
    $chave = (string) Str::uuid();
    $c = comprar($this->user, $this->p, [], ['chave' => $chave]);
    comprar($this->user, $this->p, [], ['chave' => $chave]);
    expect(Despesa::count())->toBe(1);

    CompraFluxo::cancelar($c, $this->user, 'Duplicada');
    expect(Despesa::sole())->cancelada_em->not->toBeNull()->motivo_cancelamento->toBe('Compra cancelada');
});

it('as compras antigas viram contas pagas, menos as canceladas', function () {
    comprar($this->user, $this->p, ['custo' => 5000], ['data' => Carbon::parse('2026-11-05')]);
    $cancelada = comprar($this->user, $this->p);
    CompraFluxo::cancelar($cancelada, $this->user, 'Engano');
    Despesa::query()->delete();

    DespesasDasCompras::criar();
    DespesasDasCompras::criar();

    expect(Despesa::sole())->valor_pago->toBe('50.00')->pago_em->toDateString()->toBe('2026-11-05');
});
