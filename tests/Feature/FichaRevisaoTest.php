<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\Ficha;
use App\Filament\Clinica\Resources\Fichas\Pages\Anamnese;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
});

function painel($teste): void
{
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    $teste->actingAs($teste->user);
    app(ContaAtual::class)->definirId($teste->conta->id);
}

it('um salvamento atrasado não altera a ficha que acabou de ser assinada', function () {
    $atrasada = fichaPronta($this->conta);
    $assinada = assinar($this->conta, comoConta($this->conta, fn () => Ficha::find($atrasada->id)));

    comoConta($this->conta, function () use ($atrasada, $assinada) {
        expect(fn () => FichaFluxo::salvarRespostas($atrasada, ['gestante' => ['v' => 'sim']], null, null))->toThrow(FichaTravada::class)
            ->and($assinada->fresh()->respostas['gestante']['v'])->toBe('nao');
    });
});

it('a anamnese aberta depois da assinatura avisa e vai para a ficha, sem erro', function () {
    $f = fichaPronta($this->conta);
    painel($this);
    $tela = Livewire::test(Anamnese::class, ['record' => $f->id]);

    assinar($this->conta, Ficha::find($f->id));
    app(ContaAtual::class)->definirId($this->conta->id);

    $tela->set('data.respostas.gestante.v', 'sim')->assertRedirect("/fichas/{$f->id}");
});

it('continuar para o termo salva antes de sair', function () {
    $f = fichaPronta($this->conta);
    painel($this);

    Livewire::test(Anamnese::class, ['record' => $f->id])->callAction('termo')
        ->assertRedirect(route('fichas.termo', $f->id));
});

it('o nome de quem conduziu e de quem assinou continua na ficha se o usuário for excluído', function () {
    $profissional = criarUsuario($this->conta);
    $profissional->update(['name' => 'Dra. Que Saiu']);
    $f = fichaPronta($this->conta);

    $f = comoConta($this->conta, function () use ($f, $profissional) {
        $f = FichaFluxo::assinar($f, FichaFluxo::selo($f->fresh()), ['termo' => true, 'cuidados' => true], assinaturaPng(), $profissional, null, null);
        FichaFluxo::registrarAplicacao($f, ['pontos' => []], $profissional);

        return FichaFluxo::finalizar($f, $profissional, assinaturaPng(), 'CRM', '1');
    });

    $profissional->delete();

    comoConta($this->conta, function () use ($f) {
        $f = $f->fresh();
        expect($f->profissional_nome)->toBe('Dra. Que Saiu')->and($f->assinada_conduzida_nome)->toBe('Dra. Que Saiu')
            ->and(view('pdf.ficha', ['ficha' => $f])->render())->toContain('Dra. Que Saiu');
    });
});

it('com o aparelho na mão do paciente, o painel só volta com a senha', function () {
    $f = fichaPronta($this->conta);
    $outra = fichaPronta($this->conta);
    $this->actingAs($this->user);

    $this->get("/fichas/{$f->id}/termo-do-paciente")->assertOk();

    foreach (['/pacientes', '/fichas', "/fichas/{$f->id}", "/fichas/{$outra->id}/termo-do-paciente", "/fichas/{$f->id}/pdf"] as $url) {
        $this->get($url)->assertRedirect("/fichas/{$f->id}/devolver");
    }

    $this->get("/fichas/{$f->id}/devolver")->assertOk()->assertSee('senha');
    $this->from("/fichas/{$f->id}/devolver")->post("/fichas/{$f->id}/devolver", ['senha' => 'errada'])->assertSessionHasErrors('senha');
    $this->get('/pacientes')->assertRedirect("/fichas/{$f->id}/devolver");

    $this->post("/fichas/{$f->id}/devolver", ['senha' => 'senha-de-teste'])->assertRedirect("/fichas/{$f->id}");
    $this->get('/pacientes')->assertOk();
});

it('termo com perguntas pendentes não trava o aparelho', function () {
    $f = fichaPronta($this->conta);
    comoConta($this->conta, fn () => FichaFluxo::salvarRespostas($f, [], null, null));

    $this->actingAs($this->user)->get("/fichas/{$f->id}/termo-do-paciente")->assertOk();
    $this->get('/pacientes')->assertOk();
});

it('o PDF do mapa não arredonda o volume em mL', function () {
    Http::fake(['*' => Http::response('%PDF-1.4 fake', 200)]);
    $f = assinar($this->conta, fichaPronta($this->conta, 'acido_hialuronico'));
    $m = comoConta($this->conta, fn () => FichaFluxo::registrarAplicacao($f, ['pontos' => [['id' => 'a', 'v' => 'f', 'x' => 100, 'y' => 154, 'u' => 0.25, 'r' => 8]]], $this->user));

    $this->actingAs($this->user)->get("/mapas-de-aplicacao/{$m->id}/pdf")->assertOk();

    Http::assertSent(fn ($r) => str_contains($r->body(), '<td>0,25</td>'));
});

it('o quadro do profissional e as fotos de etiqueta não dependem do CSS recompilado', function () {
    expect(file_get_contents(resource_path('views/filament/forms/assinatura.blade.php')))->toContain('border: 2px dashed')
        ->and(file_get_contents(resource_path('views/filament/fichas/aplicacao.blade.php')))->toContain('height: 8rem');
});

it('no plano em mL a tabela ocupa a largura toda, para a coluna agulha/cânula caber no tablet', function () {
    $acido = assinar($this->conta, fichaPronta($this->conta, 'acido_hialuronico'));
    $toxina = assinar($this->conta, fichaPronta($this->conta));

    $this->actingAs($this->user)->get("/fichas/{$acido->id}/aplicacao")->assertOk()->assertSee('data-mapa-colunas="1"', false);
    $this->actingAs($this->user)->get("/fichas/{$toxina->id}/aplicacao")->assertOk()->assertSee('data-mapa-colunas="2"', false);
});
