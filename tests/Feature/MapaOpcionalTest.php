<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Fichas\TipoPlano;
use App\Filament\Clinica\Resources\Fichas\Pages\Aplicacao;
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

function ponto(): array
{
    return ['id' => 'a', 'v' => 'f', 'x' => 100, 'y' => 50, 'u' => 4];
}

function semMapa($conta, string $chave = 'toxina'): void
{
    comoConta($conta, fn () => FichaModelo::where('chave', $chave)->first()->update(['usa_mapa' => false]));
}

/** Modelo "Sem plano", como o de uma anamnese simples. */
function semPlano($conta): void
{
    comoConta($conta, fn () => FichaModelo::where('chave', 'toxina')->first()->update(['tipo_plano' => TipoPlano::Nenhum]));
}

it('usa o mapa por padrão, também em ficha antiga sem a chave no retrato', function () {
    $f = fichaPronta($this->conta);

    comoConta($this->conta, function () use ($f) {
        expect($f->fresh()->usaMapa())->toBeTrue();

        $copia = $f->copia_modelo;
        unset($copia['usa_mapa']);
        $f->update(['copia_modelo' => $copia]);

        expect($f->fresh()->usaMapa())->toBeTrue();
    });
});

it('sem mapa, registra a aplicação sem guardar pontos e deixa finalizar', function () {
    semMapa($this->conta);
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($f) {
        expect($f->fresh()->usaMapa())->toBeFalse();

        $m = FichaFluxo::registrarAplicacao($f, ['aplicada_em' => Fuso::hoje(), 'lote' => 'AB1', 'pontos' => [ponto()]], $this->user);

        expect($m->pontos)->toBe([])->and($m->lote)->toBe('AB1');
        FichaFluxo::finalizar($f, $this->user, assinaturaPng(), 'CRBM', '1');
    });
});

it('adiciona o mapa numa ficha assinada e remove enquanto não há pontos', function () {
    semMapa($this->conta);
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($f) {
        expect(FichaFluxo::adicionarMapa($f->fresh(), $this->user)->usaMapa())->toBeTrue()
            ->and(FichaFluxo::removerMapa($f->fresh(), $this->user)->usaMapa())->toBeFalse();

        FichaFluxo::adicionarMapa($f->fresh(), $this->user);
        FichaFluxo::registrarAplicacao($f, ['aplicada_em' => Fuso::hoje(), 'pontos' => [ponto()]], $this->user);

        expect(fn () => FichaFluxo::removerMapa($f->fresh(), $this->user))->toThrow(FichaInvalida::class);
    });
});

it('modelo sem plano: adicionar o mapa pede a unidade e passa a exigir a aplicação', function () {
    semPlano($this->conta);
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($f) {
        expect($f->fresh()->usaMapa())->toBeFalse()
            ->and(fn () => FichaFluxo::adicionarMapa($f->fresh(), $this->user))->toThrow(FichaInvalida::class);

        $com = FichaFluxo::adicionarMapa($f->fresh(), $this->user, 'mL');

        expect($com->tipoPlano())->toBe(TipoPlano::Volume)
            ->and(fn () => FichaFluxo::finalizar($f, $this->user, assinaturaPng(), 'CRBM', '1'))->toThrow(FichaInvalida::class);

        expect(FichaFluxo::removerMapa($f->fresh(), $this->user)->tipoPlano())->toBe(TipoPlano::Nenhum);
    });
});

it('recepção não adiciona e ficha finalizada não muda', function () {
    semMapa($this->conta);
    $f = assinar($this->conta, fichaPronta($this->conta));
    $recepcao = criarUsuario($this->conta, PapelUsuario::Recepcao);

    comoConta($this->conta, function () use ($f, $recepcao) {
        expect(fn () => FichaFluxo::adicionarMapa($f->fresh(), $recepcao))->toThrow(FichaInvalida::class);

        FichaFluxo::registrarAplicacao($f, ['aplicada_em' => Fuso::hoje()], $this->user);
        FichaFluxo::finalizar($f, $this->user, assinaturaPng(), 'CRBM', '1');

        expect(fn () => FichaFluxo::adicionarMapa($f->fresh(), $this->user))->toThrow(FichaTravada::class);
    });
});

it('nova versão mantém o mapa adicionado', function () {
    semMapa($this->conta);
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($f) {
        FichaFluxo::adicionarMapa($f->fresh(), $this->user);

        expect(FichaFluxo::novaVersao($f->fresh(), $this->user)->fresh()->usaMapa())->toBeTrue();
    });
});

it('as telas oferecem o botão e o PDF sem mapa não traz o rosto', function () {
    semMapa($this->conta);
    $f = assinar($this->conta, fichaPronta($this->conta));

    $this->actingAs($this->user);
    comoConta($this->conta, function () use ($f) {
        Filament::setTenant($this->conta);
        $html = fn () => view('pdf.ficha', ['ficha' => $f->fresh()])->render();

        Livewire::test(Aplicacao::class, ['record' => $f->id])
            ->assertSee('Esta ficha está sem mapa de aplicação')
            ->callAction('adicionarMapa')
            ->assertDontSee('Esta ficha está sem mapa de aplicação');

        FichaFluxo::removerMapa($f->fresh(), $this->user);

        Livewire::test(VerFicha::class, ['record' => $f->id])
            ->assertSee('não incluído nesta ficha')
            ->callAction('adicionarMapa')
            ->assertDontSee('não incluído nesta ficha');

        FichaFluxo::removerMapa($f->fresh(), $this->user);
        FichaFluxo::registrarAplicacao($f, ['aplicada_em' => Fuso::hoje(), 'lote' => 'AB1'], $this->user);

        expect($html())->toContain('AB1')->not->toContain('class="rostos-foto"')->not->toContain('<th>Região</th>');
    });
});
