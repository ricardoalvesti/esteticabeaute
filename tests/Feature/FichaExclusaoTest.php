<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\StatusFicha;
use App\Filament\Clinica\Resources\Fichas\Pages\ListFichas;
use App\Filament\Clinica\Resources\Fichas\Pages\VerFicha;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
});

function revogada($teste): Ficha
{
    $f = assinar($teste->conta, fichaPronta($teste->conta));
    comoConta($teste->conta, fn () => FichaFluxo::registrarAplicacao($f, ['pontos' => []], $teste->user));

    return comoConta($teste->conta, fn () => FichaFluxo::revogar($f, assinaturaPng(), null, $teste->user));
}

function autenticar($teste): void
{
    $teste->actingAs($teste->user);
    app(ContaAtual::class)->definirId($teste->conta->id);
}

it('exclui rascunho e revogada sem apagar nada, e registra quem fez', function () {
    $rascunho = fichaPronta($this->conta);
    $revogada = revogada($this);

    comoConta($this->conta, function () use ($rascunho, $revogada) {
        FichaFluxo::excluir($rascunho, $this->user);
        FichaFluxo::excluir($revogada, $this->user);

        expect(Ficha::count())->toBe(0)->and(Ficha::onlyTrashed()->count())->toBe(2)
            ->and(Ficha::withTrashed()->find($revogada->id)->mapas()->count())->toBe(1)
            ->and(Activity::where('description', 'excluída')->where('causer_id', $this->user->id)->count())->toBe(2);
    });
});

it('não exclui ficha assinada, finalizada ou substituída', function () {
    $assinada = assinar($this->conta, fichaPronta($this->conta));
    $substituida = assinar($this->conta, fichaPronta($this->conta));
    $finalizada = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($assinada, $substituida, $finalizada) {
        FichaFluxo::novaVersao($substituida, $this->user);
        FichaFluxo::registrarAplicacao($finalizada, ['pontos' => []], $this->user);
        FichaFluxo::finalizar($finalizada, $this->user, assinaturaPng(), 'CRBM', '1');

        foreach ([$assinada, $substituida->fresh(), $finalizada->fresh()] as $f) {
            expect(fn () => FichaFluxo::excluir($f, $this->user))->toThrow(FichaTravada::class)
                ->and(fn () => $f->fresh()->delete())->toThrow(FichaTravada::class);
        }
    });
});

it('recepção exclui rascunho, mas não ficha revogada; apagar de vez é proibido', function () {
    $this->conta->update(['fichas_recepcao_preenche' => true]);
    $recepcao = criarUsuario($this->conta, PapelUsuario::Recepcao);
    $rascunho = fichaPronta($this->conta);
    $revogada = revogada($this);

    comoConta($this->conta, function () use ($recepcao, $rascunho, $revogada) {
        expect(fn () => FichaFluxo::excluir($revogada, $recepcao))->toThrow(FichaInvalida::class)
            ->and(fn () => $rascunho->fresh()->forceDelete())->toThrow(FichaTravada::class);

        FichaFluxo::excluir($rascunho, $recepcao);
        expect(Ficha::onlyTrashed()->count())->toBe(1);
    });
});

it('excluir a nova versão mantém a anterior substituída', function () {
    $antiga = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($antiga) {
        FichaFluxo::excluir(FichaFluxo::novaVersao($antiga, $this->user), $this->user);

        expect($antiga->fresh()->status)->toBe(StatusFicha::Substituida);
    });
});

it('a lista esconde a excluída e o filtro mostra', function () {
    $fica = fichaPronta($this->conta);
    $sai = fichaPronta($this->conta);
    autenticar($this);

    Livewire::test(ListFichas::class)
        ->callTableAction('excluir', $sai)
        ->assertCanSeeTableRecords([$fica])->assertCanNotSeeTableRecords([$sai])
        ->filterTable('excluidas', false)
        ->assertCanSeeTableRecords([Ficha::withTrashed()->find($sai->id)])->assertCanNotSeeTableRecords([$fica]);
});

it('a excluída abre só para leitura, com PDF marcado, e não aceita edição nem assinatura', function () {
    $f = fichaPronta($this->conta);
    autenticar($this);

    Livewire::test(VerFicha::class, ['record' => $f->id])->callAction('excluir')->assertHasNoActionErrors();

    $this->get("/fichas/{$f->id}")->assertOk()->assertSee('Ficha excluída');
    Livewire::test(VerFicha::class, ['record' => $f->id])
        ->assertActionHidden('excluir')->assertActionHidden('continuar')->assertActionHidden('termo')->assertActionVisible('pdf');
    expect(view('pdf.ficha', ['ficha' => Ficha::withTrashed()->find($f->id)])->render())->toContain('FICHA EXCLUÍDA');
    $this->get("/fichas/{$f->id}/anamnese")->assertNotFound();
    $this->get("/fichas/{$f->id}/aplicacao")->assertNotFound();
    $this->get("/fichas/{$f->id}/termo-do-paciente")->assertNotFound();
});
