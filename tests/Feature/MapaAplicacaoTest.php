<?php

use App\Domain\Aplicacao\Diluicao;
use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Aplicacao\RostoAnatomico;
use App\Domain\Pacientes\Models\Paciente;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../Support.php';

function novoMapa($conta, Paciente $p, array $extra = []): MapaAplicacao
{
    return comoConta($conta, fn () => MapaAplicacao::create($extra + [
        'paciente_id' => $p->id, 'aplicada_em' => today(),
        'pontos' => [['id' => 'a', 'x' => 40, 'y' => 30, 'u' => 4], ['id' => 'b', 'x' => 60, 'y' => 30, 'u' => 4.5]],
    ]));
}

it('calcula concentração, volume e marcas da seringa', function () {
    $d = Diluicao::tente(100, '2,5');

    expect($d->concentracao())->toBe(40.0)
        ->and($d->unidadesPorDecimoMl())->toBe(4.0)
        ->and($d->volumeMl(4))->toBe(0.1)
        ->and($d->marcasSeringa(4))->toEqualWithDelta(10.0, 0.0001)
        ->and($d->dosesPorFrasco(4))->toBe(25.0);
});

it('recusa valores vazios, zero, negativos ou texto', function (mixed $u, mixed $ml) {
    expect(Diluicao::tente($u, $ml))->toBeNull();
})->with([[0, 2], [100, 0], ['', ''], ['abc', 2], [-10, 2], [100, -1]]);

it('formata números em português sem zeros inúteis', function () {
    expect(Diluicao::formatar(40.0))->toBe('40')->and(Diluicao::formatar(0.125, 3))->toBe('0,125')->and(Diluicao::formatar(1234.5))->toBe('1.234,5');
});

it('soma o total e sanea os pontos ao salvar', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana']));

    $m = novoMapa($conta, $p, ['pontos' => [
        ['id' => 'a', 'x' => 40, 'y' => 30, 'u' => '4,5', 'nome' => 'Glabela'],
        ['id' => 'b', 'x' => 999, 'y' => -5, 'u' => 9999],
        ['x' => 'lixo', 'y' => 1, 'u' => 3],
        'texto solto',
    ]]);

    expect($m->pontos)->toHaveCount(2)
        ->and($m->pontos[1]['x'])->toEqual(200)->and($m->pontos[1]['y'])->toEqual(0)->and($m->pontos[1]['u'])->toEqual(500)
        ->and($m->total_unidades)->toEqual(504.5);
});

it('guarda vista, região e rastreio e converte mapa antigo para a vista de frente', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana']));

    $m = novoMapa($conta, $p, [
        'sexo' => 'x',
        'pontos' => [
            ['id' => 'a', 'v' => 'd', 'x' => 108, 'y' => 46, 'u' => 6],
            ['id' => 'b', 'x' => 50, 'y' => 40, 'u' => 4],
        ],
        'rastreio' => ['etiquetas' => [['produto' => 'Toxina', 'lote' => 'L1', 'validade' => '08/2027'], 'lixo'], 'instr' => [1 => 'A', 99 => 'A', 2 => 'Z']],
    ]);

    expect($m->sexo)->toBe('f')
        ->and($m->pontos[0]['v'])->toBe('d')->and($m->pontos[0]['r'])->toBe(1)
        ->and($m->pontos[1]['v'])->toBe('f')->and($m->pontos[1]['x'])->toEqual(100)
        ->and($m->rastreio['etiquetas'])->toHaveCount(1)->and($m->rastreio['instr'])->toBe([1 => 'A']);
});

it('soma as unidades por região e lado do paciente', function () {
    $t = RostoAnatomico::tabela([
        ['v' => 'f', 'x' => 66, 'u' => 10, 'r' => 3],
        ['v' => 'f', 'x' => 134, 'u' => 8, 'r' => 3],
        ['v' => 'd', 'x' => 100, 'u' => 2, 'r' => 3],
        ['v' => 'e', 'x' => 100, 'u' => 1, 'r' => 3],
    ], [3 => 'C']);

    expect($t[3]['d'])->toEqual(12)->and($t[3]['e'])->toEqual(9)->and($t[3]['instr'])->toBe('C')->and($t[1]['d'])->toEqual(0);
});

it('limita a quantidade de pontos', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana']));
    $muitos = array_map(fn ($i) => ['id' => "p$i", 'x' => 10, 'y' => 10, 'u' => 1], range(1, 100));

    expect(novoMapa($conta, $p, ['pontos' => $muitos])->pontos)->toHaveCount(MapaAplicacao::MAX_PONTOS);
});

it('não mostra mapas de outra clínica', function () {
    $a = criarConta('A');
    $b = criarConta('B');
    $pa = comoConta($a, fn () => Paciente::create(['nome' => 'Ana']));
    novoMapa($a, $pa);

    expect(comoConta($b, fn () => MapaAplicacao::count()))->toBe(0)->and(comoConta($a, fn () => MapaAplicacao::count()))->toBe(1);
});

it('a lista, o formulário e a calculadora carregam', function (string $url) {
    $conta = criarConta();
    comoConta($conta, fn () => Paciente::create(['nome' => 'Ana']));

    $this->actingAs(criarUsuario($conta))->get($url)->assertOk();
})->with(['/mapas-de-aplicacao', '/mapas-de-aplicacao/novo', '/calculadora-de-diluicao']);

it('a edição abre com o mapa existente e o formulário repete o último', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana']));
    $m = novoMapa($conta, $p, ['produto' => 'Produto X', 'frasco_unidades' => 100, 'diluente_ml' => 2]);

    $this->actingAs(criarUsuario($conta))->get("/mapas-de-aplicacao/{$m->id}/editar")->assertOk()->assertSee('Produto X');
});

it('repetir traz produto e diluição mas não o lote', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana']));
    novoMapa($conta, $p, ['produto' => 'Produto Y', 'lote' => 'LOTE-ANTIGO', 'frasco_unidades' => 100, 'diluente_ml' => 2]);

    $this->actingAs(criarUsuario($conta))->get("/mapas-de-aplicacao/novo?paciente={$p->id}&repetir=1")
        ->assertOk()->assertSee('Produto Y')->assertDontSee('LOTE-ANTIGO');
});

it('gera o PDF do mapa', function () {
    Http::fake(['*' => Http::response('%PDF-1.4 fake', 200)]);
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana']));
    $m = novoMapa($conta, $p, ['frasco_unidades' => 100, 'diluente_ml' => 2.5]);

    $this->actingAs(criarUsuario($conta))->get("/mapas-de-aplicacao/{$m->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

    Http::assertSent(fn ($r) => str_contains($r->body(), 'Mapa de aplicação') && str_contains($r->body(), 'Total: 8,5 U') && str_contains($r->body(), '40 U/mL'));
});

it('o PDF de mapa de outra clínica dá 404', function () {
    $a = criarConta('A');
    $b = criarConta('B');
    $pa = comoConta($a, fn () => Paciente::create(['nome' => 'Ana']));
    $m = novoMapa($a, $pa);

    $this->actingAs(criarUsuario($b))->get("/mapas-de-aplicacao/{$m->id}/pdf")->assertNotFound();
});
