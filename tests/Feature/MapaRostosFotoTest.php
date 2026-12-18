<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Aplicacao\RostoAnatomico;
use App\Domain\Pacientes\Models\Paciente;
use App\Support\Fuso;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
});

it('os rostos do mapa são as fotografias novas, na proporção do desenho', function (string $s) {
    [$l, $a] = getimagesize(public_path(RostoAnatomico::caminhoFoto($s)));

    expect($l)->toBeGreaterThanOrEqual(800)->and($a / $l)->toEqualWithDelta(RostoAnatomico::ALTURA / RostoAnatomico::LARGURA, 0.005);
})->with(['f', 'm']);

it('não sobra rosto ilustrado nem tela para escolher rosto', function () {
    expect(file_exists(public_path('img/mapa/rosto-ilustrado-f.jpg')))->toBeFalse()
        ->and(file_exists(public_path('img/mapa/rosto-ilustrado-m.jpg')))->toBeFalse();

    $this->actingAs($this->user)->get('/configurar-mapa')->assertNotFound();
});

it('a tela do mapa novo e o PDF usam a mesma foto, e mapa salvo continua igual', function () {
    $p = comoConta($this->conta, fn () => Paciente::create(['nome' => 'Ana']));
    $m = comoConta($this->conta, fn () => MapaAplicacao::create([
        'paciente_id' => $p->id, 'aplicada_em' => Fuso::hoje(), 'pontos' => [['id' => 'a', 'v' => 'f', 'x' => 80, 'y' => 84, 'u' => 4]],
    ]));

    $this->actingAs($this->user)->get('/mapas-de-aplicacao/novo')->assertOk()
        ->assertSee('img/mapa/rosto-f.jpg', false)->assertSee('img/mapa/rosto-m.jpg', false)->assertDontSee('rosto-ilustrado', false);
    $this->actingAs($this->user)->get("/mapas-de-aplicacao/{$m->id}/editar")->assertOk()->assertSee('img/mapa/rosto-f.jpg', false);

    $pdf = comoConta($this->conta, fn () => view('pdf.mapa-aplicacao', ['mapa' => $m->fresh(), 'clinica' => $this->conta])->render());

    expect(str_contains($pdf, base64_encode(file_get_contents(public_path('img/mapa/rosto-f.jpg')))))->toBeTrue();
});
