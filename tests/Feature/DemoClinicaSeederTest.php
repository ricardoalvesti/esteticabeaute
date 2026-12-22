<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Estoque\EstoqueFluxo;
use App\Domain\Estoque\Models\Compra;
use App\Domain\Financeiro\Models\Despesa;
use App\Domain\Financeiro\Models\PacientePacote;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Inicio\PainelInicio;
use App\Domain\Produtos\Models\Produto;
use Database\Seeders\DemoClinicaSeeder;
use Database\Seeders\PlanoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('a clínica de exemplo nasce completa, com vendas, e rodar de novo não duplica', function () {
    $this->seed([PlanoSeeder::class, DemoClinicaSeeder::class]);
    $this->seed(DemoClinicaSeeder::class);

    $vendas = app(ContaAtual::class)->comoConta(Conta::where('email', 'contato@aurora.demo')->sole(), fn () => Venda::with('parcelas')->orderBy('id')->get());

    expect($vendas->map(fn (Venda $v) => [(string) $v->total, $v->parcelas->count()])->all())->toBe([['180.00', 1], ['900.00', 3], ['120.00', 1], ['1500.00', 3]]);

    $saldo = app(ContaAtual::class)->comoConta(Conta::where('email', 'contato@aurora.demo')->sole(), fn () => PacientePacote::sole()->restantes());
    expect($saldo)->toBe(8);

    $estoque = app(ContaAtual::class)->comoConta(Conta::where('email', 'contato@aurora.demo')->sole(), fn () => [
        Compra::count(), EstoqueFluxo::saldo(Produto::whereNotNull('controla_estoque_desde')->sole()), app(PainelInicio::class)->estoque(),
    ]);
    expect($estoque)->toBe([1, 16000, ['1 lote vence em até 60 dias']]);
});

it('a demonstração tem contas pagas, vencidas e da compra', function () {
    $this->seed([PlanoSeeder::class, DemoClinicaSeeder::class]);
    app(ContaAtual::class)->definirId(Conta::where('email', 'contato@aurora.demo')->sole()->id);

    expect(Despesa::count())->toBe(6)->and(Despesa::query()->pagas()->count())->toBe(1)
        ->and(app(PainelInicio::class)->contas())->toBe(['1 conta vencida', '1 conta vence em até 7 dias']);
});
