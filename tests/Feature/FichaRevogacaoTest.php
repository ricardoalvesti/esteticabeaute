<?php

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Fichas\StatusFicha;
use App\Support\Fuso;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
});

it('revoga sem apagar o que foi assinado', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));
    $quando = $f->assinada_em->toIso8601String();

    comoConta($this->conta, fn () => FichaFluxo::revogar($f, assinaturaPng(), 'Prefiro esperar', $this->user));

    comoConta($this->conta, function () use ($f, $quando) {
        $f = $f->fresh();
        expect($f->status)->toBe(StatusFicha::Revogada)
            ->and($f->assinada_em->toIso8601String())->toBe($quando)
            ->and($f->respostas)->toHaveKey('gestante')
            ->and($f->revogada_em)->not->toBeNull()
            ->and($f->revogacao_motivo)->toBe('Prefiro esperar');
        Storage::disk('docs')->assertExists($f->revogacao_assinatura_path);
    });
});

it('só revoga ficha assinada', function () {
    $rascunho = fichaPronta($this->conta);
    $finalizada = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($rascunho, $finalizada) {
        $finalizada->update(['status' => StatusFicha::Finalizada]);

        expect(fn () => FichaFluxo::revogar($rascunho, assinaturaPng(), null, $this->user))->toThrow(FichaTravada::class)
            ->and(fn () => FichaFluxo::revogar($finalizada, assinaturaPng(), null, $this->user))->toThrow(FichaTravada::class);
    });
});

it('a nova versão usa o modelo atual, aproveita respostas e pede nova assinatura', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($f) {
        FichaModelo::where('chave', 'toxina')->first()->update(['termo_paciente' => 'Texto revisado']);
        $nova = FichaFluxo::novaVersao($f, $this->user)->fresh();

        expect($nova->status)->toBe(StatusFicha::Rascunho)
            ->and($nova->assinada_em)->toBeNull()
            ->and($nova->versao_anterior_id)->toBe($f->id)
            ->and($nova->copia_modelo['termo_paciente'])->toBe('Texto revisado')
            ->and($nova->respostas['gestante']['v'])->toBe('nao')
            ->and($f->fresh()->status)->toBe(StatusFicha::Substituida);
    });
});

it('revogada continua revogada depois da nova versão', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($f) {
        $f = FichaFluxo::revogar($f, assinaturaPng(), null, $this->user);
        FichaFluxo::novaVersao($f, $this->user);

        expect($f->fresh()->status)->toBe(StatusFicha::Revogada);
    });
});

it('não cria nova versão de ficha com aplicação registrada', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($f) {
        MapaAplicacao::create(['paciente_id' => $f->paciente_id, 'ficha_id' => $f->id, 'aplicada_em' => Fuso::hoje(), 'pontos' => []]);

        expect(fn () => FichaFluxo::novaVersao($f, $this->user))->toThrow(FichaInvalida::class);
    });
});

it('o paciente revoga pela tela própria', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));

    $this->actingAs($this->user)->get("/fichas/{$f->id}/revogar")->assertOk()->assertSee('revogar o meu consentimento')->assertSee(Fuso::local($f->assinada_em)->format('d/m/Y'));
    $this->actingAs($this->user)->post("/fichas/{$f->id}/revogar", ['assinatura' => assinaturaPng(), 'motivo' => 'x'])->assertRedirect("/fichas/{$f->id}/devolver");

    comoConta($this->conta, fn () => expect($f->fresh()->status)->toBe(StatusFicha::Revogada));
});

it('abre o resumo em qualquer situação', function (StatusFicha $status) {
    $f = fichaPronta($this->conta);

    if ($status !== StatusFicha::Rascunho) {
        $f = assinar($this->conta, $f);
    }

    if (! in_array($status, [StatusFicha::Rascunho, StatusFicha::Assinada], true)) {
        comoConta($this->conta, fn () => $f->update(['status' => $status]));
    }

    $this->actingAs($this->user)->get("/fichas/{$f->id}")->assertOk()->assertSee($status->getLabel());
})->with(StatusFicha::cases());
