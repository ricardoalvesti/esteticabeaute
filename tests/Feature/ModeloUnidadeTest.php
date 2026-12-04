<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Fichas\TipoPlano;
use App\Domain\Produtos\Models\Produto;
use App\Filament\Clinica\Resources\FichaModelos\Pages\EditFichaModelo;
use App\Filament\Clinica\Resources\Fichas\Pages\Aplicacao;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->modelo = comoConta($this->conta, fn () => FichaModelo::where('chave', 'toxina')->first());
    comoConta($this->conta, function () {
        Produto::create(['descricao' => 'Toxina 100', 'unidade' => 'U']);
        Produto::create(['descricao' => 'Gel 1', 'unidade' => 'mL']);
    });
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
});

function comoAdmin($teste): void
{
    $teste->actingAs($teste->user);
    app(ContaAtual::class)->definirId($teste->conta->id);
}

it('mostra forma e unidade, e salvar sem mudar não altera o modelo', function () {
    comoAdmin($this);

    Livewire::test(EditFichaModelo::class, ['record' => $this->modelo->id])
        ->assertFormSet(['forma' => 'regiao', 'unidade_aplicacao' => 'U', 'usa_rastreio' => true])
        ->call('save')->assertHasNoFormErrors();

    expect($this->modelo->fresh()->tipo_plano)->toBe(TipoPlano::Unidades)->and($this->modelo->fresh()->versao)->toBe(1);
});

it('troca a unidade e a forma de registrar', function () {
    comoAdmin($this);
    $tela = Livewire::test(EditFichaModelo::class, ['record' => $this->modelo->id]);

    $tela->fillForm(['unidade_aplicacao' => 'mL', 'produtos' => ['Gel 1'], 'usa_rastreio' => false])->call('save')->assertHasNoFormErrors();
    $m = $this->modelo->fresh();
    expect($m->tipo_plano)->toBe(TipoPlano::Volume)->and($m->produtos)->toBe(['Gel 1'])->and($m->copia()['usa_rastreio'])->toBeFalse();

    $tela->fillForm(['forma' => 'sessoes'])->call('save')->assertHasNoFormErrors();
    expect($this->modelo->fresh()->tipo_plano)->toBe(TipoPlano::Sessoes);
});

it('não aceita produto de outra unidade, mas mantém o que o modelo já usava', function () {
    comoAdmin($this);

    Livewire::test(EditFichaModelo::class, ['record' => $this->modelo->id])
        ->fillForm(['produtos' => ['Gel 1']])->call('save')->assertHasFormErrors();

    $this->modelo->update(['produtos' => ['Produto que saiu do cadastro']]);

    Livewire::test(EditFichaModelo::class, ['record' => $this->modelo->id])->call('save')->assertHasNoFormErrors();
    expect($this->modelo->fresh()->produtos)->toBe(['Produto que saiu do cadastro']);
});

it('a ficha sugere os produtos do modelo ou, sem eles, o cadastro da unidade', function () {
    $semProdutos = assinar($this->conta, fichaPronta($this->conta));
    $this->modelo->update(['produtos' => ['Escolhido no modelo']]);
    $comProdutos = assinar($this->conta, fichaPronta($this->conta));
    comoAdmin($this);

    Livewire::test(Aplicacao::class, ['record' => $semProdutos->id])->assertSeeHtml('value="Toxina 100"')->assertDontSeeHtml('value="Gel 1"');
    Livewire::test(Aplicacao::class, ['record' => $comProdutos->id])->assertSeeHtml('value="Escolhido no modelo"')->assertDontSeeHtml('value="Toxina 100"');
});
