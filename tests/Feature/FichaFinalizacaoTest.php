<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\StatusFicha;
use App\Filament\Clinica\Resources\Fichas\Pages\VerFicha;
use App\Support\Fuso;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
});

function comAplicacao($teste): Ficha
{
    $f = assinar($teste->conta, fichaPronta($teste->conta));
    comoConta($teste->conta, fn () => FichaFluxo::registrarAplicacao($f, ['aplicada_em' => Fuso::hoje(), 'pontos' => []], $teste->user));

    return $f;
}

it('finaliza com a assinatura e guarda o conselho na ficha e no cadastro', function () {
    $f = comAplicacao($this);

    comoConta($this->conta, fn () => FichaFluxo::finalizar($f, $this->user, assinaturaPng(), ' CRBM ', '1234'));

    comoConta($this->conta, function () use ($f) {
        $f = $f->fresh();
        expect($f->status)->toBe(StatusFicha::Finalizada)->and($f->conselho)->toBe('CRBM')->and($f->conselho_numero)->toBe('1234')
            ->and($f->finalizada_por)->toBe($this->user->id)->and($this->user->fresh()->conselho_numero)->toBe('1234');
        Storage::disk('docs')->assertExists($f->assinatura_profissional_path);
    });
});

it('exige aplicação, conselho e quem possa aplicar', function () {
    $semAplicacao = assinar($this->conta, fichaPronta($this->conta));
    $f = comAplicacao($this);
    $recepcao = criarUsuario($this->conta, PapelUsuario::Recepcao);

    comoConta($this->conta, function () use ($semAplicacao, $f, $recepcao) {
        expect(fn () => FichaFluxo::finalizar($semAplicacao, $this->user, assinaturaPng(), 'CRBM', '1'))->toThrow(FichaInvalida::class, 'aplicação')
            ->and(fn () => FichaFluxo::finalizar($f, $this->user, assinaturaPng(), '', '1'))->toThrow(FichaInvalida::class, 'conselho')
            ->and(fn () => FichaFluxo::finalizar($f, $recepcao, assinaturaPng(), 'CRBM', '1'))->toThrow(FichaInvalida::class);
    });
});

it('depois de finalizada não muda mais', function () {
    $f = comAplicacao($this);
    comoConta($this->conta, fn () => FichaFluxo::finalizar($f, $this->user, assinaturaPng(), 'CRBM', '1'));
    $quando = comoConta($this->conta, fn () => $f->fresh()->finalizada_em->toIso8601String());
    $this->travel(5)->minutes();

    comoConta($this->conta, function () use ($f, $quando) {
        expect(fn () => FichaFluxo::finalizar($f, $this->user, assinaturaPng(), 'CRBM', '1'))->toThrow(FichaTravada::class)
            ->and(fn () => FichaFluxo::revogar($f, assinaturaPng(), null, $this->user))->toThrow(FichaTravada::class)
            ->and(fn () => FichaFluxo::registrarAplicacao($f, ['pontos' => []], $this->user))->toThrow(FichaTravada::class)
            ->and($f->fresh()->finalizada_em->toIso8601String())->toBe($quando);
    });
});

it('finaliza pela tela da ficha', function () {
    $f = comAplicacao($this);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);

    Livewire::test(VerFicha::class, ['record' => $f->id])
        ->callAction('finalizar', ['conselho' => 'CRBM', 'conselho_numero' => '99', 'assinatura' => assinaturaPng()])
        ->assertHasNoActionErrors();

    expect(Ficha::find($f->id)->status)->toBe(StatusFicha::Finalizada);
});
