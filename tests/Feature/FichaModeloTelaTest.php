<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Filament\Clinica\Resources\FichaModelos\Pages\EditFichaModelo;
use App\Filament\Clinica\Resources\FichaModelos\Pages\ListFichaModelos;
use Filament\Facades\Filament;
use Livewire\Livewire;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->modelo = comoConta($this->conta, fn () => FichaModelo::where('chave', 'toxina')->first());
});

function noPainel($teste): void
{
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    $teste->actingAs($teste->user);
    app(ContaAtual::class)->definirId($teste->conta->id);
}

it('o administrador abre a edição do modelo', function () {
    $this->actingAs($this->user)->get("/modelos-de-ficha/{$this->modelo->id}/editar")->assertOk();
});

it('quem não é administrador não entra nos modelos', function () {
    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Profissional))->get('/modelos-de-ficha')->assertForbidden();
});

it('salvar sem mudar nada mantém a versão; mudar o texto sobe a versão sem mexer nas fichas', function () {
    $ficha = fichaPronta($this->conta);
    noPainel($this);

    Livewire::test(EditFichaModelo::class, ['record' => $this->modelo->id])->call('save')->assertHasNoFormErrors();
    expect($this->modelo->fresh()->versao)->toBe(1)->and($this->modelo->fresh()->perguntas)->toBe($this->modelo->perguntas);

    Livewire::test(EditFichaModelo::class, ['record' => $this->modelo->id])
        ->fillForm(['termo_paciente' => 'Texto novo da clínica'])->call('save')->assertHasNoFormErrors();

    expect($this->modelo->fresh()->versao)->toBe(2)
        ->and($ficha->fresh()->copia_modelo['termo_paciente'])->toContain('Toxina Botulínica A');
});

it('liga os procedimentos escolhidos, só os da própria clínica', function () {
    $outra = criarConta('Outra');
    $alheio = comoConta($outra, fn () => Procedimento::create(['nome' => 'Alheio']));
    noPainel($this);
    $meu = Procedimento::create(['nome' => 'Botox']);

    Livewire::test(EditFichaModelo::class, ['record' => $this->modelo->id])
        ->fillForm(['procedimentos_ids' => [$meu->id]])->call('save')->assertHasNoFormErrors();
    expect($meu->fresh()->ficha_modelo_id)->toBe($this->modelo->id);

    // Um id de outra clínica, forçado no formulário, não liga nada.
    Livewire::test(EditFichaModelo::class, ['record' => $this->modelo->id])
        ->fillForm(['procedimentos_ids' => [$alheio->id]])->call('save');

    comoConta($outra, fn () => expect($alheio->fresh()->ficha_modelo_id)->toBeNull());
});

it('copia um modelo sem ligar à chave padrão', function () {
    noPainel($this);

    Livewire::test(ListFichaModelos::class)->callTableAction('copiar', $this->modelo);

    $copia = FichaModelo::where('nome', 'Toxina botulínica (cópia)')->first();
    expect($copia)->not->toBeNull()->and($copia->chave)->toBeNull()->and($copia->versao)->toBe(1)
        ->and($copia->perguntas)->toBe($this->modelo->perguntas);
});

it('dá um código estável a perguntas novas e sem repetir', function () {
    noPainel($this);

    $this->modelo->update(['perguntas' => [
        ['texto' => 'Nova', 'tipo' => 'sim_nao', 'alerta' => true],
        ['id' => 'x', 'texto' => 'A', 'tipo' => 'qualquer'],
        ['id' => 'x', 'texto' => 'B', 'tipo' => 'texto'],
        ['id' => 'v', 'texto' => '   '],
    ]]);

    $p = $this->modelo->fresh()->perguntas;
    expect($p)->toHaveCount(3)->and(array_unique(array_column($p, 'id')))->toHaveCount(3)
        ->and($p[1]['tipo'])->toBe('sim_nao')->and($p[0]['id'])->not->toBe('');
});
