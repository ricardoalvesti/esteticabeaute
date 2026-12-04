<?php

use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\Models\FichaModelo;
use App\Support\Fuso;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
});

function html($conta, Ficha $f): string
{
    return comoConta($conta, fn () => view('pdf.ficha', ['ficha' => $f->fresh()])->render());
}

it('a ficha assinada sai com o texto aceito da época, os aceites e o código', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));
    comoConta($this->conta, fn () => FichaModelo::where('chave', 'toxina')->first()->update(['termo_paciente' => 'Texto novo']));

    $h = html($this->conta, $f);

    expect($h)->toContain('Aplicação de Toxina Botulínica A')->not->toContain('Texto novo')
        ->toContain('Uso de imagem (opcional): não autorizado')->toContain($f->hash)
        ->toContain('data:image/png;base64,')->toContain('Está grávida ou amamentando?');
});

it('mostra a revogação', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));
    comoConta($this->conta, fn () => FichaFluxo::revogar($f, assinaturaPng(), 'Desisti', $this->user));

    expect(html($this->conta, $f))->toContain('CONSENTIMENTO REVOGADO')->toContain('Desisti');
});

it('o rascunho sai em branco para assinar no papel', function () {
    $f = fichaPronta($this->conta, 'bioestimulador');

    expect(html($this->conta, $f))->toContain('Assinatura do paciente')->toContain('3ª sessão')->not->toContain('data:image/png');
});

it('traz o plano de tratamento de cada tipo', function (string $chave, array $dados, ?int $sessao, array $esperado) {
    $f = assinar($this->conta, fichaPronta($this->conta, $chave));
    comoConta($this->conta, fn () => FichaFluxo::registrarAplicacao($f, $dados + ['aplicada_em' => Fuso::hoje(), 'lote' => 'LOTE-77'], $this->user, $sessao));

    $h = html($this->conta, $f);

    foreach ([...$esperado, 'LOTE-77'] as $texto) {
        expect($h)->toContain($texto);
    }
})->with([
    'unidades' => ['toxina', ['pontos' => [['id' => 'a', 'v' => 'f', 'x' => 100, 'y' => 50, 'u' => 12, 'r' => 1]]], null, ['Zigomático', '12 U', '12 centro']],
    'volume' => ['acido_hialuronico', ['pontos' => [['id' => 'a', 'v' => 'f', 'x' => 100, 'y' => 154, 'u' => 0.7, 'r' => 9]], 'rastreio' => ['plano' => [9 => 'Submucoso']]], null, ['Lábios', '0,7 mL', 'Submucoso']],
    'sessões' => ['bioestimulador', ['pontos' => [], 'rastreio' => ['sessao' => ['regiao' => 'Terço médio', 'frascos' => 2]]], 1, ['Terço médio', '2 frascos']],
]);

it('gera o PDF e nega a outra clínica', function () {
    Http::fake(['*' => Http::response('%PDF-1.4 fake', 200)]);
    $f = assinar($this->conta, fichaPronta($this->conta));

    $this->actingAs($this->user)->get("/fichas/{$f->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs(criarUsuario(criarConta('Outra')))->get("/fichas/{$f->id}/pdf")->assertNotFound();
});
