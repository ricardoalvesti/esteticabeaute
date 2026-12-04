<?php

use App\Domain\Aplicacao\Diluicao;
use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Aplicacao\RostoAnatomico;
use App\Domain\Aplicacao\TipoDiluicao;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\StatusFicha;
use App\Filament\Clinica\Pages\CalculadoraDiluicao;
use App\Filament\Clinica\Resources\Aplicacao\MapaAplicacaoResource;
use App\Domain\Pacientes\Models\Paciente;
use App\Support\Fuso;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/../FichaSupport.php';

function novoMapa($conta, Paciente $p, array $extra = []): MapaAplicacao
{
    return comoConta($conta, fn () => MapaAplicacao::create($extra + [
        'paciente_id' => $p->id, 'aplicada_em' => Fuso::hoje(),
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

it('calcula o diluente de cada tipo', function (int $u, float $seca, float $molhada) {
    expect(TipoDiluicao::Seca->diluenteMl($u))->toBe($seca)
        ->and(TipoDiluicao::Molhada->diluenteMl($u))->toBe($molhada);
})->with([[150, 1.5, 3.0], [300, 3.0, 6.0]]);

it('identifica o tipo pelo diluente', function () {
    expect(TipoDiluicao::identificar(150, 1.5))->toBe(TipoDiluicao::Seca)
        ->and(TipoDiluicao::identificar(150, 3))->toBe(TipoDiluicao::Molhada)
        ->and(TipoDiluicao::identificar(150, 2))->toBeNull()
        ->and(TipoDiluicao::identificar(0, 0))->toBeNull()
        ->and(TipoDiluicao::identificar(33.3, 0.33))->toBe(TipoDiluicao::Seca)
        ->and(TipoDiluicao::identificar(33, 0.66))->toBe(TipoDiluicao::Molhada);
});

it('formata números em português sem zeros inúteis', function () {
    expect(Diluicao::formatar(40.0))->toBe('40')->and(Diluicao::formatar(0.125, 3))->toBe('0,125')->and(Diluicao::formatar(1234.5))->toBe('1.234,5');
});

function naCalculadora(Closure $teste): void
{
    $conta = criarConta();
    test()->actingAs(criarUsuario($conta));
    comoConta($conta, fn () => $teste(Livewire::test(CalculadoraDiluicao::class)));
}

it('preenche o diluente pelo tipo e pelo frasco', fn () => naCalculadora(function ($tela) {
    $tela->assertSet('tipo', 'seca')
        ->set('frasco', '150')->assertSet('diluente', '1,5')
        ->call('escolherTipo', 'molhada')->assertSet('diluente', '3')
        ->call('escolher', 'frasco', '300')->assertSet('diluente', '6')
        ->set('dose', '4')->assertSee('50 U/mL')->assertSee('0,08 mL')
        ->call('limpar')->assertSet('tipo', 'seca')->assertSet('diluente', '');
}));

it('aceita ajuste do diluente e avisa fora do padrão', fn () => naCalculadora(function ($tela) {
    $tela->set('frasco', '150')
        ->call('escolher', 'diluente', '3')->assertSet('tipo', 'molhada')->assertDontSee('Diluente fora do padrão')
        ->set('diluente', '1.5')->assertSet('tipo', 'seca')
        ->set('diluente', '1,50')->assertDontSee('Diluente fora do padrão')
        ->set('diluente', '2')->assertSet('tipo', 'seca')
        ->assertSee('Diluente fora do padrão. Para este frasco: seca 1,5 mL, molhada 3 mL.')->assertSee('75 U/mL')
        ->set('frasco', '300')->assertSet('diluente', '3');
}));

it('calcula o diluente do Dysport pelo fator', fn () => naCalculadora(function ($tela) {
    $tela->set('frasco', '150')->set('dose', '4')
        ->call('escolherProduto', 'dysport')->assertSet('frasco', '')->assertSet('dose', '')->assertSet('fator', '2.5')
        ->set('frasco', '500')->assertSet('diluente', '2')->assertSee('250 U Speywood/mL')
        ->assertSee('Unidades Speywood não são intercambiáveis com outras marcas. Confira a bula.')
        ->set('dose', '10')->assertSee('0,04 mL')
        ->call('escolherTipo', 'molhada')->assertSet('diluente', '4')
        ->call('escolherTipo', 'seca')->call('escolherFator', '3')->assertSet('diluente', '1,67')->assertDontSee('Diluente fora do padrão')
        ->call('escolher', 'frasco', '300')->assertSet('diluente', '1')
        ->call('limpar')->assertSet('produto', 'padrao')->assertSet('fator', '2.5');
}));

it('protege o Dysport de ajustes e valores inválidos', fn () => naCalculadora(function ($tela) {
    $tela->set('frasco', '150')->call('escolherFator', '3')->assertSet('diluente', '1,5')
        ->call('escolherProduto', 'outro')->assertSet('produto', 'padrao')
        ->call('escolherProduto', 'dysport')->call('escolherFator', '9')->assertSet('fator', '2.5')
        ->set('frasco', '500')->set('diluente', '5')
        ->assertSee('Diluente fora do padrão. Para este frasco: seca 2 mL, molhada 4 mL.');
}));

// Com debounce, um toque em Dysport logo após digitar deixava a dose do outro produto no campo.
it('envia os campos da calculadora sem atraso', fn () => naCalculadora(function ($tela) {
    $tela->assertSeeHtml('wire:model.live="dose"')->assertDontSeeHtml('wire:model.live.debounce');
}));

it('lida com frasco vazio, enorme e tipo inválido', fn () => naCalculadora(function ($tela) {
    $tela->set('frasco', '100000')->assertSet('diluente', '1000')
        ->set('frasco', 'abc')->assertSet('diluente', '')
        ->set('frasco', '')->assertSet('diluente', '')
        ->call('escolherTipo', 'outro')->assertSet('tipo', 'seca');
}));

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
        'desenho' => 'vetor',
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

    Http::assertSent(fn ($r) => str_contains($r->body(), 'Mapa de aplicação') && str_contains($r->body(), 'Total de unidades') && str_contains($r->body(), '8,5 U') && str_contains($r->body(), '40 U/mL'));
});

it('o PDF de mapa de outra clínica dá 404', function () {
    $a = criarConta('A');
    $b = criarConta('B');
    $pa = comoConta($a, fn () => Paciente::create(['nome' => 'Ana']));
    $m = novoMapa($a, $pa);

    $this->actingAs(criarUsuario($b))->get("/mapas-de-aplicacao/{$m->id}/pdf")->assertNotFound();
});

it('o conjunto da toxina numera pelos músculos', function () {
    expect(RostoAnatomico::regioes('toxina')[7])->toBe('Mentoniano')
        ->and(RostoAnatomico::regiaoMaisProxima('f', 100, 180, 'toxina'))->toBe(7)
        ->and(RostoAnatomico::regioes()[7])->toBe('Nariz');

    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana']));
    $m = novoMapa($conta, $p, ['desenho' => 'vetor', 'conjunto_regioes' => 'toxina', 'pontos' => [['id' => 'a', 'v' => 'f', 'x' => 100, 'y' => 180, 'u' => 2, 'r' => 99]]]);

    expect($m->pontos[0]['r'])->toBe(7);
});

it('guarda quatro etiquetas, o plano por região e os dados da sessão', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana']));

    $m = novoMapa($conta, $p, ['unidade' => 'mL', 'rastreio' => [
        'etiquetas' => array_fill(0, 6, ['produto' => 'P', 'lote' => 'L', 'validade' => '08/2027']),
        'plano' => [6 => ' Supraperiosteal ', 99 => 'x'],
        'sessao' => ['regiao' => 'Malar', 'frascos' => 999],
    ]]);

    expect($m->rastreio['etiquetas'])->toHaveCount(4)
        ->and($m->rastreio['plano'])->toBe([6 => 'Supraperiosteal'])
        ->and($m->rastreio['sessao'])->toEqual(['regiao' => 'Malar', 'frascos' => 50])
        ->and($m->totalFormatado())->toBe('8,5 mL');
});

it('repetir ignora mapa de sessões e mapa de ficha', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana']));
    $toxina = novoMapa($conta, $p, ['aplicada_em' => Fuso::hoje()->subMonth()]);
    novoMapa($conta, $p, ['unidade' => 'frasco']);

    comoConta($conta, fn () => expect(MapaAplicacaoResource::ultimoDoPaciente($p->id)->id)->toBe($toxina->id));
});

it('mapa de ficha só grava com a ficha assinada', function () {
    Storage::fake('docs');
    $conta = criarConta();
    $rascunho = fichaPronta($conta);
    $assinada = assinar($conta, fichaPronta($conta));

    comoConta($conta, function () use ($rascunho, $assinada) {
        $dados = fn ($f) => ['paciente_id' => $f->paciente_id, 'ficha_id' => $f->id, 'aplicada_em' => Fuso::hoje(), 'pontos' => []];

        expect(fn () => MapaAplicacao::create($dados($rascunho)))->toThrow(FichaTravada::class);

        $m = MapaAplicacao::create($dados($assinada));
        $assinada->update(['status' => StatusFicha::Finalizada]);

        expect(fn () => $m->fresh()->update(['produto' => 'x']))->toThrow(FichaTravada::class)
            ->and(fn () => $m->fresh()->delete())->toThrow(FichaTravada::class);
    });
});
