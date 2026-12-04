<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Produtos\Models\Marca;
use App\Domain\Produtos\Models\Produto;
use App\Filament\Clinica\Resources\Produtos\Pages\CreateProduto;
use App\Filament\Clinica\Resources\Produtos\Pages\ListProdutos;
use Filament\Facades\Filament;
use Livewire\Livewire;

require_once __DIR__.'/../Support.php';

beforeEach(function () {
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
});

it('monta o rótulo com a marca e sugere só os ativos da unidade e da clínica', function () {
    comoConta(criarConta('Outra'), fn () => Produto::create(['descricao' => 'Alheio', 'unidade' => 'U']));

    comoConta($this->conta, function () {
        $marca = Marca::create(['nome' => 'Marca Fictícia']);
        Produto::create(['descricao' => 'Toxina 100', 'unidade' => 'U', 'marca_id' => $marca->id]);
        Produto::create(['descricao' => 'Gel 1', 'unidade' => 'mL']);
        Produto::create(['descricao' => 'Antigo', 'unidade' => 'U', 'ativo' => false]);

        expect(Produto::sugestoes('U'))->toBe(['Toxina 100 · Marca Fictícia'])
            ->and(Produto::sugestoes('mL'))->toBe(['Gel 1'])
            ->and(Produto::sugestoes())->toBe(['Gel 1', 'Toxina 100 · Marca Fictícia']);
    });
});

it('administrador e profissional entram; recepção não', function (PapelUsuario $papel, int $status) {
    $u = criarUsuario($this->conta, $papel);

    $this->actingAs($u)->get('/produtos')->assertStatus($status);
    $this->actingAs($u)->get('/marcas')->assertStatus($status);
})->with([[PapelUsuario::Admin, 200], [PapelUsuario::Profissional, 200], [PapelUsuario::Recepcao, 403]]);

it('cadastra o produto criando a marca na mesma tela', function () {
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);

    Livewire::test(CreateProduto::class)
        ->callFormComponentAction('marca_id', 'createOption', data: ['nome' => 'Nova Marca'])
        ->fillForm(['descricao' => 'Gel 2', 'unidade' => 'mL'])
        ->call('create')->assertHasNoFormErrors();

    expect(Produto::where('descricao', 'Gel 2')->first()->rotulo())->toBe('Gel 2 · Nova Marca');
    Livewire::test(ListProdutos::class)->assertTableActionDoesNotExist('delete');
});
