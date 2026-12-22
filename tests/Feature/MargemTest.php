<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\ContaAtual;
use App\Domain\Estoque\Models\Fornecedor;
use App\Domain\Financeiro\Margem;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Produtos\Models\Produto;
use App\Filament\Clinica\Resources\Financeiro\Pages\ViewVenda;
use App\Filament\Clinica\Resources\Produtos\Pages\ListProdutos;
use App\Support\Fuso;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

require_once __DIR__.'/../EstoqueSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->actingAs($this->user);
    $this->creme = Produto::create(['descricao' => 'Creme', 'unidade' => 'un', 'preco' => '120.00', 'custo' => '50.00']);
    $this->item = fn (Produto $p, int $qtd = 1, int $preco = 12000) => ['tipo' => 'produto', 'id' => $p->id, 'quantidade' => $qtd, 'preco' => $preco];
});

it('desconta custo, desconto e taxa da maquininha', function () {
    forma('Crédito à vista')->update(['taxa_percentual' => '3.00']);
    $v = vender($this->user, 0, ['itens' => [($this->item)($this->creme, 2)], 'desconto' => 4000, 'forma_pagamento_id' => forma('Crédito à vista')->id]);

    expect(Margem::da($v))->toBe(['custo' => 10000, 'taxas' => 600, 'margem' => 9400, 'percentual' => 47, 'faltam' => []]);

    VendaFluxo::estornar($v->recebimentos->sole(), $this->user, 'Engano');
    expect(Margem::da($v->fresh())['taxas'])->toBe(0);
});

it('o que foi dispensado sai da margem', function () {
    $v = vender($this->user, 0, ['itens' => [($this->item)($this->creme)], 'condicao' => 'sinal', 'sinal' => 8000, 'vezes' => 1]);
    VendaFluxo::dispensar($v->parcelas->last(), $this->user, 'Desistiu');

    expect(Margem::da($v->fresh()))->margem->toBe(3000)->percentual->toBe(37);
});

it('sem o custo de um item, diz qual falta em vez de inventar', function () {
    $sem = Produto::create(['descricao' => 'Sérum', 'unidade' => 'un']);
    $v = vender($this->user, 0, ['itens' => [($this->item)($this->creme), ($this->item)($sem)]]);

    expect(Margem::da($v))->margem->toBeNull()->custo->toBeNull()->faltam->toBe(['Sérum']);
});

it('venda grátis ou cancelada', function () {
    $v = vender($this->user, 0, ['itens' => [($this->item)($this->creme, 1, 0)]]);
    expect(Margem::da($v))->margem->toBe(-5000)->percentual->toBeNull();

    VendaFluxo::cancelar($v, $this->user, 'Engano');
    expect(Margem::da($v->fresh()))->margem->toBeNull()->faltam->toBe([]);
});

it('com estoque, vale o custo do lote que saiu', function () {
    ligarEstoque();
    $this->creme->update(['controla_estoque_desde' => '2026-01-01']);
    comprar($this->user, $this->creme, ['custo' => 4000, 'validade' => Carbon::parse('2027-01-31')]);
    comprar($this->user, $this->creme, ['custo' => 6000, 'validade' => Carbon::parse('2027-06-30')]);
    $v = vender($this->user, 0, ['itens' => [($this->item)($this->creme, 2)]]);

    expect(Margem::da($v)['custo'])->toBe(10000)->and($v->itens->sole()->custo_unitario)->toBe('60.00');
});

it('o material aplicado no atendimento toma o lugar do custo estimado', function () {
    ligarEstoque();
    $toxina = produtoControlado(['descricao' => 'Toxina']);
    comprar($this->user, $toxina);
    $proc = Procedimento::create(['nome' => 'Toxina', 'preco' => '1200.00', 'custo' => '500.00']);
    $a = Atendimento::create(['paciente_id' => Paciente::create(['nome' => 'Ana'])->id, 'procedimento_id' => $proc->id, 'data_hora' => Fuso::agora(), 'status' => 'realizado']);
    $v = vender($this->user, 0, ['paciente_id' => $a->paciente_id, 'atendimento_id' => $a->id, 'itens' => [['tipo' => 'procedimento', 'id' => $proc->id, 'quantidade' => 1, 'preco' => 120000]]]);
    expect(Margem::da($v)['custo'])->toBe(50000);

    MapaAplicacao::create(['paciente_id' => $a->paciente_id, 'atendimento_id' => $a->id, 'aplicada_em' => Fuso::hoje(), 'produto' => 'Toxina', 'pontos' => [['id' => '1', 'x' => 90, 'y' => 60, 'r' => 1, 'u' => 40]]]);
    expect(Margem::da($v->fresh())['custo'])->toBe(32000);
});

it('a venda mostra margem e fornecedor só ao administrador', function () {
    comprar($this->user, $this->creme, ['custo' => 5000]);
    $v = vender($this->user, 0, ['itens' => [($this->item)($this->creme)]]);
    Livewire::test(ViewVenda::class, ['record' => $v->id])->assertSee('R$ 70,00 (58%)')->assertSee('Distribuidora Fictícia');

    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Recepcao));
    Livewire::test(ViewVenda::class, ['record' => $v->id])->assertDontSee('70,00')->assertDontSee('Distribuidora Fictícia')->assertDontSee('Margem');
});

it('a lista de produtos mostra a margem de cada um', function () {
    Livewire::test(ListProdutos::class)->assertSee('70,00 (58%)');
});

it('se só parte do material está no estoque, fica a estimativa', function (string $regiao2) {
    ligarEstoque();
    comprar($this->user, produtoControlado(['descricao' => 'Anestésico']), ['custo' => 2000]);
    Produto::create(['descricao' => 'Sem controle', 'unidade' => 'U']);
    $proc = Procedimento::create(['nome' => 'Preenchimento', 'preco' => '1200.00', 'custo' => '500.00']);
    $a = Atendimento::create(['paciente_id' => Paciente::create(['nome' => 'Ana'])->id, 'procedimento_id' => $proc->id, 'data_hora' => Fuso::agora(), 'status' => 'realizado']);
    MapaAplicacao::create(['paciente_id' => $a->paciente_id, 'atendimento_id' => $a->id, 'aplicada_em' => Fuso::hoje(), 'produto' => 'Anestésico', 'rastreio' => ['produtos' => [2 => $regiao2]],
        'pontos' => [['id' => '1', 'x' => 90, 'y' => 60, 'r' => 1, 'u' => 40], ['id' => '2', 'x' => 95, 'y' => 90, 'r' => 2, 'u' => 40]]]);
    $v = vender($this->user, 0, ['paciente_id' => $a->paciente_id, 'atendimento_id' => $a->id, 'itens' => [['tipo' => 'procedimento', 'id' => $proc->id, 'quantidade' => 1, 'preco' => 120000]]]);

    expect(Margem::da($v)['custo'])->toBe(50000);
})->with(['Sem controle', 'Não cadastrado']);

it('o fornecedor mostrado é o do lote que saiu', function () {
    ligarEstoque();
    $this->creme->update(['controla_estoque_desde' => '2026-01-01']);
    comprar($this->user, $this->creme, ['validade' => Carbon::parse('2027-01-31')], ['fornecedor_id' => Fornecedor::create(['nome' => 'Fornecedor Antigo'])->id]);
    comprar($this->user, $this->creme, ['validade' => Carbon::parse('2027-06-30')]);
    $v = vender($this->user, 0, ['itens' => [($this->item)($this->creme)]]);

    Livewire::test(ViewVenda::class, ['record' => $v->id])->assertSee('Fornecedor Antigo')->assertDontSee('Distribuidora Fictícia');
});
