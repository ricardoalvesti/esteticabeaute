<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\FormasPadrao;
use App\Domain\Financeiro\Models\FormaPagamento;
use App\Domain\Planos\Models\Plano;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Produtos\Models\Produto;
use App\Filament\Clinica\Resources\Procedimentos\Pages\EditProcedimento;
use Filament\Facades\Filament;
use Livewire\Livewire;

require_once __DIR__.'/../FinanceiroSupport.php';

beforeEach(function () {
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
});

it('toda clínica nasce com cinco formas de pagamento, sem duplicar', function () {
    FormasPadrao::criarPara($this->conta);

    comoConta($this->conta, fn () => expect(FormaPagamento::count())->toBe(5)
        ->and(FormaPagamento::orderBy('ordem')->first()->nome)->toBe('Pix'));
});

it('o administrador define preço e custo', function () {
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);
    $p = Procedimento::create(['nome' => 'Limpeza']);

    Livewire::test(EditProcedimento::class, ['record' => $p->id])
        ->fillForm(['preco' => '1.234,56', 'custo' => '1.234'])
        ->call('save')->assertHasNoFormErrors();

    expect($p->fresh()->preco)->toBe('1234.56')->and($p->fresh()->custo)->toBe('1234.00');

    // Abrir e salvar de novo não muda nada.
    Livewire::test(EditProcedimento::class, ['record' => $p->id])->call('save');
    expect($p->fresh()->preco)->toBe('1234.56');
});

it('a recepção vê o preço, não muda e não vê o custo', function () {
    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Recepcao));
    app(ContaAtual::class)->definirId($this->conta->id);
    $p = Procedimento::create(['nome' => 'Limpeza', 'preco' => '180.00', 'custo' => '40.00']);

    Livewire::test(EditProcedimento::class, ['record' => $p->id])
        ->assertFormFieldIsHidden('custo')
        ->assertFormFieldIsDisabled('preco')
        ->fillForm(['nome' => 'Limpeza de pele'])
        ->call('save')->assertHasNoFormErrors();

    expect($p->fresh()->only(['nome', 'preco', 'custo']))->toBe(['nome' => 'Limpeza de pele', 'preco' => '180.00', 'custo' => '40.00']);
});

it('item de venda não aparece nas fichas', function () {
    comoConta($this->conta, function () {
        Produto::create(['descricao' => 'Creme', 'unidade' => 'un']);
        Produto::create(['descricao' => 'Gel', 'unidade' => 'mL']);

        expect(Produto::sugestoes())->toBe(['Gel']);
    });
});

it('só o administrador configura as formas', function (PapelUsuario $papel, int $status) {
    $this->actingAs(criarUsuario($this->conta, $papel))->get('/formas-de-pagamento')->assertStatus($status);
})->with([[PapelUsuario::Admin, 200], [PapelUsuario::Recepcao, 403], [PapelUsuario::Profissional, 403]]);

it('plano sem o módulo financeiro bloqueia até o administrador', function () {
    $plano = Plano::create(['nome' => 'Sem financeiro', 'preco_mensal' => 0, 'modulo_financeiro' => false]);
    $this->conta->update(['plano_id' => $plano->id]);

    $this->actingAs($this->user->fresh())->get('/formas-de-pagamento')->assertForbidden();
});

it('o custo nem chega ao navegador de quem não administra', function (string $pagina, Closure $criar, PapelUsuario $papel) {
    app(ContaAtual::class)->definirId($this->conta->id);
    $registro = $criar instanceof Closure ? $criar() : $criar;

    $this->actingAs(criarUsuario($this->conta, $papel));
    $tela = Livewire::test($pagina, ['record' => $registro->id]);
    expect($tela->get('data.custo'))->toBeNull()->and(json_encode($tela->snapshot))->not->toContain('47.11')->not->toContain('47,11');

    $this->actingAs($this->user);
    Livewire::test($pagina, ['record' => $registro->id])->assertSet('data.custo', '47,11');
})->with([
    [EditProcedimento::class, fn () => Procedimento::create(['nome' => 'A', 'custo' => '47.11']), PapelUsuario::Recepcao],
    [App\Filament\Clinica\Resources\Exames\Pages\EditExame::class, fn () => App\Domain\Exames\Models\Exame::create(['nome' => 'A', 'custo' => '47.11']), PapelUsuario::Recepcao],
    [App\Filament\Clinica\Resources\Produtos\Pages\EditProduto::class, fn () => Produto::create(['descricao' => 'A', 'unidade' => 'un', 'custo' => '47.11']), PapelUsuario::Profissional],
]);

it('recusa preço negativo', function () {
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);
    $p = Procedimento::create(['nome' => 'Limpeza']);

    Livewire::test(EditProcedimento::class, ['record' => $p->id])->fillForm(['preco' => '-50,00'])->call('save')->assertHasFormErrors(['preco']);
});

it('quem tem registro no financeiro não é excluído da equipe, só desativado', function () {
    app(ContaAtual::class)->definirId($this->conta->id);
    $recepcao = criarUsuario($this->conta, PapelUsuario::Recepcao);
    $sem = criarUsuario($this->conta, PapelUsuario::Recepcao);
    vender($recepcao);
    $this->actingAs($this->user);

    Livewire::test(App\Filament\Clinica\Resources\Equipe\Pages\EditEquipe::class, ['record' => $recepcao->id])->callAction('delete')->assertNotified('Esta pessoa tem registros no Financeiro');
    Livewire::test(App\Filament\Clinica\Resources\Equipe\Pages\EditEquipe::class, ['record' => $sem->id])->callAction('delete');

    expect($recepcao->fresh())->not->toBeNull()->and($sem->fresh())->toBeNull();
});
