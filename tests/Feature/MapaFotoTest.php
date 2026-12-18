<?php

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Aplicacao\RostoAnatomico;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Support\Fuso;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->paciente = comoConta($this->conta, fn () => Paciente::create(['nome' => 'Ana']));
});

function mapaFoto($teste, array $extra = []): MapaAplicacao
{
    return comoConta($teste->conta, fn () => MapaAplicacao::create($extra + [
        'paciente_id' => $teste->paciente->id, 'aplicada_em' => Fuso::hoje(), 'produto' => 'Produto Geral',
        'pontos' => [['id' => 'a', 'v' => 'f', 'x' => 80, 'y' => 84, 'u' => 4], ['id' => 'b', 'v' => 'f', 'x' => 100, 'y' => 208, 'u' => 4.5]],
    ]));
}

it('mapa novo usa a foto de frente com as 16 regiões da tabela', function () {
    $m = mapaFoto($this, ['conjunto_regioes' => 'toxina']);

    expect($m->desenho)->toBe('foto')->and($m->conjunto_regioes)->toBe('foto')
        ->and(array_values(RostoAnatomico::regioes('foto')))->toBe([
            'Frontal', 'Temporal', 'Glabelar', 'Orbicular dos olhos', 'Infra-orbital', 'Zigomático', 'Malar', 'Nariz', 'Lábios',
            'Nasolabial', 'Labiomentual', 'Mandíbula (ângulo)', 'Mandíbula (corpo)', 'Mento', 'Submento', 'Cervical',
        ])
        ->and($m->pontos[0]['r'])->toBe(1)->and($m->pontos[1]['r'])->toBe(14)
        ->and(RostoAnatomico::regiaoMaisProxima('f', 98, 205, 'foto', 'm'))->toBe(14);
});

it('mapa antigo continua no desenho e nas regiões antigas', function () {
    $m = mapaFoto($this, ['desenho' => 'vetor', 'pontos' => [['id' => 'a', 'v' => 'd', 'x' => 108, 'y' => 46, 'u' => 6]]]);

    expect($m->desenho)->toBe('vetor')->and($m->conjunto_regioes)->toBe('padrao')->and($m->pontos[0]['v'])->toBe('d');
});

it('a ficha de toxina também usa a tabela nova', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));

    $m = comoConta($this->conta, fn () => FichaFluxo::registrarAplicacao($f, ['pontos' => []], $this->user));

    expect($m->desenho)->toBe('foto')->and($m->conjunto_regioes)->toBe('foto');
});

it('guarda produto por região e linhas livres, e soma tudo no total', function () {
    $m = mapaFoto($this, ['rastreio' => [
        'produtos' => [1 => ' Outro produto ', 99 => 'x'],
        'extras' => [['nome' => 'Platisma', 'produto' => 'P', 'qtd' => '3', 'instr' => 'A'], ['nome' => '', 'qtd' => 'abc', 'instr' => 'Z'], ['nome' => 'sobra', 'qtd' => 9]],
    ]]);

    expect($m->rastreio['produtos'])->toBe([1 => 'Outro produto'])
        ->and($m->rastreio['extras'])->toHaveCount(2)
        ->and($m->rastreio['extras'][1]['instr'])->toBe('')
        ->and($m->total_unidades)->toEqual(11.5);
});

it('separa direita, esquerda e centro', function () {
    $t = RostoAnatomico::tabela([
        ['v' => 'f', 'x' => 80, 'u' => 2, 'r' => 1], ['v' => 'f', 'x' => 120, 'u' => 3, 'r' => 1], ['v' => 'f', 'x' => 101, 'u' => 1, 'r' => 1],
    ], [], 'foto');

    expect([$t[1]['d'], $t[1]['e'], $t[1]['c']])->toEqual([2, 3, 1])
        ->and(RostoAnatomico::quantidade($t[1]))->toBe('2 / 3 + 1 centro')
        ->and(RostoAnatomico::quantidade($t[2]))->toBe('');
});

it('dá uma cor a cada quantidade de unidades', function (float $u, string $unidade, string $cor) {
    expect(RostoAnatomico::cor($u, $unidade))->toBe($cor);
})->with([[1, 'U', '#1e88e5'], [2, 'U', '#fdd835'], [3, 'U', '#43a047'], [4, 'U', '#fb8c00'], [0.5, 'U', '#d81b60'], [6, 'U', '#d81b60'], [1, 'mL', '#c13d5c']]);

it('a tela nova mostra só a frente, sem músculos, com os números escondidos', function () {
    $this->actingAs($this->user)->get('/mapas-de-aplicacao/novo')->assertOk()
        ->assertSee('Mostrar números das regiões')->assertSee('numeros: false', false)
        ->assertSee('Região anatômica')->assertSee('img/mapa/rosto-f.jpg', false)->assertSee('Total de unidades')
        ->assertDontSee('Lado direito')->assertDontSee('Camada');
});

it('o mapa antigo abre com as três vistas, só na pele', function () {
    $m = mapaFoto($this, ['desenho' => 'vetor']);

    $this->actingAs($this->user)->get("/mapas-de-aplicacao/{$m->id}/editar")->assertOk()
        ->assertSee('Lado direito')->assertDontSee('Camada')->assertDontSee('img/mapa/rosto-f.jpg', false);
});

it('os arquivos das fotos existem', function (string $s) {
    expect(getimagesize(public_path("img/mapa/rosto-{$s}.jpg"))[0])->toBeGreaterThanOrEqual(400);
})->with(['f', 'm']);

it('o PDF do mapa traz a foto, só as regiões aplicadas e o total', function () {
    Http::fake(['*' => Http::response('%PDF-1.4 fake', 200)]);
    $m = mapaFoto($this, ['rastreio' => ['extras' => [['nome' => 'Platisma', 'qtd' => 3]]]]);

    $this->actingAs($this->user)->get("/mapas-de-aplicacao/{$m->id}/pdf")->assertOk();

    Http::assertSent(function ($r) {
        $h = $r->body();

        foreach (['data:image/jpeg;base64,', 'Região anatômica', 'Platisma', 'Produto Geral', 'Total de unidades', '11,5 U', '#fb8c00', '4,5 centro'] as $t) {
            if (! str_contains($h, $t)) {
                return false;
            }
        }

        return ! str_contains($h, 'Lado direito') && ! str_contains($h, 'Mandíbula (corpo)');
    });
});

it('o PDF da ficha em branco sai com a foto e a tabela vazia para o papel', function () {
    $f = fichaPronta($this->conta);

    $h = comoConta($this->conta, fn () => view('pdf.ficha', ['ficha' => $f->fresh()])->render());

    expect($h)->toContain('data:image/jpeg;base64,')->toContain('Região anatômica')->toContain('Zigomático')->toContain('Total de unidades');
});
