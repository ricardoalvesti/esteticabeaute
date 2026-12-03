<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Fichas\StatusFicha;
use App\Domain\Fichas\TermoRenderizado;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    $this->conta = criarConta();
});

it('assina, trava e guarda o texto aceito', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));

    expect($f->status)->toBe(StatusFicha::Assinada)
        ->and($f->hash)->toHaveLength(64)
        ->and($f->aceites)->toBe(['termo' => true, 'cuidados' => true, 'imagem' => false])
        ->and($f->copia_modelo['texto_aceito']['paciente'])->toContain('Toxina Botulínica A')
        ->and($f->assinada_em)->not->toBeNull();

    Storage::disk('docs')->assertExists($f->assinatura_paciente_path);
});

it('recusa quando as respostas mudaram depois que a tela abriu', function () {
    $f = fichaPronta($this->conta);
    $selo = comoConta($this->conta, fn () => FichaFluxo::selo($f));

    comoConta($this->conta, function () use ($f) {
        $r = $f->respostas;
        $r['gestante'] = ['v' => 'sim'];
        FichaFluxo::salvarRespostas($f, $r, null, null);
    });

    expect(fn () => assinar($this->conta, $f, selo: $selo))->toThrow(FichaInvalida::class);
    comoConta($this->conta, fn () => expect($f->fresh()->status)->toBe(StatusFicha::Rascunho));
    expect(Storage::disk('docs')->allFiles())->toBe([]);
});

it('segunda assinatura não sobrescreve a primeira', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));
    $antes = [$f->assinada_em->toIso8601String(), $f->assinatura_paciente_path, $f->hash];

    $this->travel(5)->minutes();
    expect(fn () => assinar($this->conta, $f))->toThrow(FichaTravada::class);

    comoConta($this->conta, fn () => expect([$f->fresh()->assinada_em->toIso8601String(), $f->fresh()->assinatura_paciente_path, $f->fresh()->hash])->toBe($antes));
    expect(Storage::disk('docs')->allFiles())->toHaveCount(1);
});

it('recusa assinatura inválida sem gravar arquivo', function (Closure $png) {
    $f = fichaPronta($this->conta);

    expect(fn () => assinar($this->conta, $f, png: $png()))->toThrow(FichaInvalida::class);
    expect(Storage::disk('docs')->allFiles())->toBe([]);
})->with([
    'quadro vazio' => [fn () => assinaturaPng(false)],
    'vazio' => [fn () => ''],
    'não é PNG' => [fn () => 'data:image/png;base64,'.base64_encode('texto qualquer')],
    'grande demais' => [fn () => 'data:image/png;base64,'.base64_encode(random_bytes(400 * 1024))],
    'enorme em pixels' => [fn () => assinaturaPng(true, 2500, 100)],
]);

it('exige respostas e os dois aceites', function () {
    $f = fichaPronta($this->conta);

    expect(fn () => assinar($this->conta, $f, ['termo' => true]))->toThrow(FichaInvalida::class, 'cuidados');

    comoConta($this->conta, fn () => FichaFluxo::salvarRespostas($f, ['gestante' => ['v' => 'nao']], null, null));
    expect(fn () => assinar($this->conta, $f))->toThrow(FichaInvalida::class, 'perguntas');
});

it('exige a substância no bioestimulador e a escreve no termo', function () {
    $f = fichaPronta($this->conta, 'bioestimulador');
    comoConta($this->conta, fn () => FichaFluxo::salvarRespostas($f, $f->respostas, null, null));

    expect(fn () => assinar($this->conta, $f))->toThrow(FichaInvalida::class, 'substância');

    $f = assinar($this->conta, fichaPronta($this->conta, 'bioestimulador'));
    expect($f->copia_modelo['texto_aceito']['paciente'])->toContain('Aplicação de ácido poli-L-láctico')->not->toContain('{opcao_descricao}')
        ->and($f->copia_modelo['texto_aceito']['profissional'])->toContain('bioestimulador')->not->toContain('{procedimento}');
});

it('mudar o modelo não altera a ficha assinada', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, fn () => FichaModelo::where('chave', 'toxina')->first()->update(['termo_paciente' => 'Texto novo']));

    comoConta($this->conta, fn () => expect(TermoRenderizado::de($f->fresh())['paciente'])->toContain('Toxina Botulínica A')->not->toContain('Texto novo'));
});

it('a frase do produto só aparece com lote e validade', function () {
    $sem = fichaPronta($this->conta, 'toxina', ['nome' => 'X', 'lote' => 'L1', 'validade' => '']);
    $com = fichaPronta($this->conta, 'toxina', ['nome' => 'X', 'lote' => 'L1', 'validade' => '08/2027']);

    comoConta($this->conta, fn () => expect(TermoRenderizado::de($sem)['produto'])->toBeNull()
        ->and(TermoRenderizado::de($com)['produto'])->toContain('lote e validade'));
});

it('o paciente lê e assina pela tela própria, sem o menu da equipe', function () {
    $f = fichaPronta($this->conta);
    $user = criarUsuario($this->conta);

    $tela = $this->actingAs($user)->get("/fichas/{$f->id}/termo-do-paciente")->assertOk()
        ->assertSee('Ana, leia com calma antes de assinar')->assertSee('Assinar e devolver')->assertDontSee('fi-sidebar');

    preg_match('/name="selo" value="([a-f0-9]{64})"/', $tela->getContent(), $m);

    $this->actingAs($user)->post("/fichas/{$f->id}/termo-do-paciente", ['selo' => $m[1], 'termo' => '1', 'cuidados' => '1', 'assinatura' => assinaturaPng()])
        ->assertRedirect("/fichas/{$f->id}/devolver");

    comoConta($this->conta, fn () => expect($f->fresh()->status)->toBe(StatusFicha::Assinada));
});

it('volta para a tela com o motivo quando falta a assinatura', function () {
    $f = fichaPronta($this->conta);
    $selo = comoConta($this->conta, fn () => FichaFluxo::selo($f));

    $this->actingAs(criarUsuario($this->conta))->from("/fichas/{$f->id}/termo-do-paciente")
        ->post("/fichas/{$f->id}/termo-do-paciente", ['selo' => $selo, 'termo' => '1', 'cuidados' => '1', 'assinatura' => ''])
        ->assertRedirect("/fichas/{$f->id}/termo-do-paciente")->assertSessionHasErrors('assinatura');
});

it('protege a tela do termo por perfil e por clínica', function () {
    $f = fichaPronta($this->conta);

    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Recepcao))->get("/fichas/{$f->id}/termo-do-paciente")->assertForbidden();
    $this->actingAs(criarUsuario(criarConta('Outra')))->get("/fichas/{$f->id}/termo-do-paciente")->assertNotFound();
});
