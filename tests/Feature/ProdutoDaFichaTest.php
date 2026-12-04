<?php

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Aplicacao\ProdutoDaFicha;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\FichaFluxo;
use App\Filament\Clinica\Resources\Aplicacao\Pages\EditMapaAplicacao;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
});

const INFORMADO = ['nome' => 'Toxina Fictícia', 'lote' => 'AN-1', 'validade' => '08/2027'];

function fichaComProduto($teste, string $chave = 'toxina')
{
    return assinar($teste->conta, fichaPronta($teste->conta, $chave, INFORMADO));
}

function achado($teste, int $paciente, string $unidade = 'U'): ?array
{
    return comoConta($teste->conta, fn () => ProdutoDaFicha::ultimo($paciente, $unidade));
}

function editarMapa($teste, int $paciente, array $extra = [])
{
    $mapa = comoConta($teste->conta, fn () => MapaAplicacao::create(['paciente_id' => $paciente, 'aplicada_em' => today(), 'pontos' => []] + $extra));
    $teste->actingAs($teste->user);
    app(ContaAtual::class)->definirId($teste->conta->id);

    return Livewire::test(EditMapaAplicacao::class, ['record' => $mapa->id]);
}

function botaoDaFicha(): TestAction
{
    return TestAction::make('trazerDaFicha')->schemaComponent('da-ficha');
}

it('acha o produto da anamnese, só na mesma unidade', function () {
    $f = fichaComProduto($this);

    expect(achado($this, $f->paciente_id))->toMatchArray(['produto' => 'Toxina Fictícia', 'lote' => 'AN-1', 'validade' => '2027-08-31'])
        ->and(achado($this, $f->paciente_id, 'mL'))->toBeNull();
});

it('o que foi registrado na aplicação vale mais que o da anamnese', function () {
    $f = fichaComProduto($this);
    comoConta($this->conta, fn () => FichaFluxo::registrarAplicacao($f, ['produto' => 'Aplicado', 'lote' => 'AP-2', 'pontos' => []], $this->user));

    expect(achado($this, $f->paciente_id))->toMatchArray(['produto' => 'Aplicado', 'lote' => 'AP-2']);
});

it('ignora rascunho, revogada e outra clínica', function () {
    $rascunho = fichaPronta($this->conta, 'toxina', INFORMADO);
    $revogada = fichaComProduto($this);
    comoConta($this->conta, fn () => FichaFluxo::revogar($revogada, assinaturaPng(), 'Desistiu', $this->user));
    $boa = fichaComProduto($this);

    expect(achado($this, $rascunho->paciente_id))->toBeNull()
        ->and(achado($this, $revogada->paciente_id))->toBeNull()
        ->and(comoConta(criarConta('Outra'), fn () => ProdutoDaFicha::ultimo($boa->paciente_id, 'U')))->toBeNull();
});

it('o botão preenche só os campos vazios do mapa, e nada é salvo sozinho', function () {
    $f = fichaComProduto($this);

    $tela = editarMapa($this, $f->paciente_id, ['lote' => 'DIGITADO']);
    $tela->assertActionVisible(botaoDaFicha())->callAction(botaoDaFicha())
        ->assertFormSet(['produto' => 'Toxina Fictícia', 'lote' => 'DIGITADO']);

    $mapa = MapaAplicacao::whereNull('ficha_id')->first();
    expect($mapa->produto)->toBeNull();

    $tela->call('save')->assertHasNoFormErrors();
    expect($mapa->fresh()->produto)->toBe('Toxina Fictícia')->and($mapa->fresh()->validade->format('Y-m-d'))->toBe('2027-08-31');
});

it('sem ficha com produto, o botão não aparece', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));

    editarMapa($this, $f->paciente_id)->assertActionDoesNotExist(botaoDaFicha());
});
