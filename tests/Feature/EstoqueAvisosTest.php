<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Estoque\EstoqueFluxo;
use App\Domain\Estoque\Models\EstoqueMovimento;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Inicio\PainelInicio;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Produtos\Models\Produto;
use App\Filament\Clinica\Resources\Aplicacao\Pages\CreateMapaAplicacao;
use App\Filament\Clinica\Resources\Aplicacao\Pages\EditMapaAplicacao;
use App\Filament\Clinica\Resources\Fichas\Pages\Aplicacao;
use App\Filament\Clinica\Resources\Financeiro\Pages\CreateVenda;
use App\Filament\Clinica\Resources\Produtos\Pages\EditProduto;
use App\Filament\Clinica\Widgets\RetornosParaCombinar;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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

it('o mapa sugere o lote que sai primeiro, avisa a baixa e o que não reconheceu', function () {
    ligarEstoque();
    $p = produtoControlado(['descricao' => 'Toxina X']);
    comprar($this->user, $p, ['lote' => 'L9', 'validade' => Carbon::parse('2027-08-31')]);
    $ponto = [['id' => '1', 'x' => 90, 'y' => 60, 'r' => 1, 'u' => 30]];

    Livewire::test(CreateMapaAplicacao::class)->fillForm(['paciente_id' => Paciente::create(['nome' => 'Ana'])->id])
        ->set('data.produto', 'Toxina X')->assertSet('data.lote', 'L9')->assertSet('data.validade', fn ($v) => str_starts_with((string) $v, '2027-08-31'))
        ->set('data.pontos', $ponto)->call('create')->assertHasNoFormErrors();
    expect(ultimoAviso()['body'])->toBe('Saíram 30 U de Toxina X do estoque. Restam 70 U.');

    Livewire::test(EditMapaAplicacao::class, ['record' => MapaAplicacao::sole()->id])->set('data.produto', 'Outro nome')->call('save')->assertHasNoFormErrors();
    expect(ultimoAviso()['body'])->toContain('"Outro nome" não está no cadastro')->and(EstoqueFluxo::saldo($p))->toBe(10000);
});

it('avisa saldo negativo e lote vencido, sem bloquear', function () {
    ligarEstoque();
    $p = produtoControlado(['descricao' => 'Toxina X']);
    comprar($this->user, $p, ['lote' => 'V1', 'validade' => Carbon::parse('2026-12-01')], ['data' => Carbon::parse('2026-11-01')]);
    $f = assinar($this->conta, fichaPronta($this->conta));
    app(ContaAtual::class)->definirId($this->conta->id);

    Livewire::test(Aplicacao::class, ['record' => $f->id])->set('data.produto', 'Toxina X')->set('data.lote', 'V1')
        ->set('data.pontos', [['id' => '1', 'x' => 90, 'y' => 60, 'r' => 1, 'u' => 120]])->call('salvar');

    expect(ultimoAviso()['body'])->toContain('O lote V1 venceu em 01/12/2026')->toContain('ficou negativo (-20 U)');
});

it('com o controle desligado o aviso do mapa não muda', function () {
    Livewire::test(CreateMapaAplicacao::class)->fillForm(['paciente_id' => Paciente::create(['nome' => 'Ana'])->id, 'produto' => 'Qualquer'])->call('create');

    expect(ultimoAviso()['body'])->toBeNull();
});

it('a venda pela tela avisa quanto resta', function () {
    ligarEstoque();
    $p = produtoControlado(['descricao' => 'Creme', 'unidade' => 'un', 'preco' => '120.00']);
    comprar($this->user, $p, ['quantidade' => 3]);
    $tela = Livewire::test(CreateVenda::class)->fillForm(['paciente_id' => Paciente::create(['nome' => 'Ana'])->id, 'forma_pagamento_id' => forma()->id]);
    $linha = 'data.itens.'.array_key_first($tela->get('data.itens'));
    $tela->set("$linha.tipo", 'produto')->set("$linha.cadastro_id", $p->id)->call('create')->assertHasNoFormErrors();

    expect(ultimoAviso()['body'])->toBe('Saiu 1 un de Creme do estoque. Restam 2 un.');
});

it('o Início avisa lote vencido, vencendo e estoque baixo, sem uma consulta por produto', function () {
    ligarEstoque();
    comprar($this->user, produtoControlado(), ['validade' => Carbon::parse('2026-12-10')], ['data' => Carbon::parse('2026-12-01')]);
    comprar($this->user, produtoControlado(), ['validade' => Carbon::parse('2027-02-01')]);
    comprar($this->user, produtoControlado(['estoque_minimo' => 100]));
    Livewire::test(RetornosParaCombinar::class)->assertSee('1 lote vencido no estoque')->assertSee('1 lote vence em até 60 dias')->assertSee('1 produto com estoque baixo');

    $contar = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(PainelInicio::class)->estoque();

        return count(DB::getQueryLog());
    };
    $antes = $contar();
    array_map(fn () => comprar($this->user, produtoControlado(['estoque_minimo' => 500])), range(1, 4));
    expect($contar())->toBe($antes);

    Conta::find($this->conta->id)->update(['controla_estoque' => false]);
    expect(app(PainelInicio::class)->estoque())->toBe([]);
});

it('custo e margem não chegam ao navegador do profissional', function () {
    $p = Produto::create(['descricao' => 'Creme', 'unidade' => 'un', 'preco' => '120.00', 'custo' => '43.21']);
    ($this->entrar)(PapelUsuario::Profissional);

    $html = $this->get('/produtos')->assertOk()->getContent().Livewire::test(EditProduto::class, ['record' => $p->id])->html().json_encode(Livewire::test(EditProduto::class, ['record' => $p->id])->get('data'));
    expect($html)->not->toContain('43.21')->not->toContain('43,21')->not->toContain('76,79');
});

it('quem comprou ou mexeu no estoque não é excluído da equipe', function () {
    $outro = criarUsuario($this->conta);
    expect(Venda::temRegistroDe($outro))->toBeFalse();
    comprar($outro, Produto::create(['descricao' => 'Creme', 'unidade' => 'un']));
    expect(Venda::temRegistroDe($outro))->toBeTrue();

    $terceiro = criarUsuario($this->conta);
    ligarEstoque();
    EstoqueFluxo::contar(produtoControlado(), 100, $terceiro);
    expect(Venda::temRegistroDe($terceiro))->toBeTrue()->and(EstoqueMovimento::count())->toBe(1);
});

it('a sugestão de lote respeita a validade digitada', function () {
    ligarEstoque();
    comprar($this->user, produtoControlado(['descricao' => 'Toxina X']), ['lote' => 'L9', 'validade' => Carbon::parse('2027-08-31')]);

    Livewire::test(CreateMapaAplicacao::class)->set('data.validade', '2027-05-01')->set('data.produto', 'Toxina X')
        ->assertSet('data.lote', null)->assertSet('data.validade', fn ($v) => str_starts_with((string) $v, '2027-05-01'));
});
