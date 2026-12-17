<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Aplicacao\RostoAnatomico;
use App\Domain\Pacientes\Models\Paciente;
use App\Filament\Clinica\Pages\ConfiguracaoMapa;
use App\Support\Fuso;
use Livewire\Livewire;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->paciente = comoConta($this->conta, fn () => Paciente::create(['nome' => 'Ana']));
});

function mapaDeRosto($teste): MapaAplicacao
{
    return comoConta($teste->conta, fn () => MapaAplicacao::create([
        'paciente_id' => $teste->paciente->id, 'aplicada_em' => Fuso::hoje(), 'pontos' => [['id' => 'a', 'v' => 'f', 'x' => 80, 'y' => 84, 'u' => 4]],
    ])->fresh());
}

function fotoEmbutida(string $rosto, string $sexo = 'f'): string
{
    return base64_encode(file_get_contents(public_path(RostoAnatomico::caminhoFoto($sexo, $rosto))));
}

it('sem configurar, a clínica continua com os rostos originais', function () {
    expect(mapaDeRosto($this)->rosto)->toBe('foto');

    $this->actingAs($this->user)->get('/mapas-de-aplicacao/novo')->assertOk()
        ->assertSee('img/mapa/rosto-f.jpg', false)->assertDontSee('rosto-ilustrado', false);
});

it('administrador escolhe os rostos novos e o próximo mapa já abre com eles', function () {
    $this->actingAs($this->user);

    comoConta($this->conta, function () {
        Livewire::test(ConfiguracaoMapa::class)->assertSet('rosto', 'foto')->set('rosto', 'ilustrado')->call('salvar')->assertNotified('Configuração salva');
    });

    expect($this->conta->refresh()->mapa_rosto)->toBe('ilustrado')->and(mapaDeRosto($this)->rosto)->toBe('ilustrado');

    $this->actingAs($this->user->fresh())->get('/mapas-de-aplicacao/novo')->assertOk()
        ->assertSee('img/mapa/rosto-ilustrado-f.jpg', false)->assertSee('img/mapa/rosto-ilustrado-m.jpg', false)->assertDontSee('img/mapa/rosto-f.jpg', false);
});

it('mapa salvo mantém o rosto em que foi marcado, na tela e no PDF', function () {
    $m = mapaDeRosto($this);
    $this->conta->update(['mapa_rosto' => 'ilustrado']);
    comoConta($this->conta, fn () => $m->update(['observacoes' => 'x']));

    expect($m->fresh()?->rosto ?? $m->rosto)->toBe('foto');
    $this->actingAs($this->user)->get("/mapas-de-aplicacao/{$m->id}/editar")->assertOk()
        ->assertSee('img/mapa/rosto-f.jpg', false)->assertDontSee('rosto-ilustrado', false);

    $novo = mapaDeRosto($this);
    $pdf = fn ($mapa) => comoConta($this->conta, fn () => view('pdf.mapa-aplicacao', ['mapa' => $mapa, 'clinica' => $this->conta])->render());

    expect(str_contains($pdf($m), fotoEmbutida('foto')))->toBeTrue()
        ->and(str_contains($pdf($novo), fotoEmbutida('ilustrado')))->toBeTrue();
});

it('a ficha em branco sai com o rosto escolhido', function () {
    $f = fichaPronta($this->conta);
    $this->conta->update(['mapa_rosto' => 'ilustrado']);

    $h = comoConta($this->conta, fn () => view('pdf.ficha', ['ficha' => $f->fresh()])->render());

    expect(str_contains($h, fotoEmbutida('ilustrado')))->toBeTrue()->and(str_contains($h, fotoEmbutida('foto')))->toBeFalse();
});

it('a escolha de uma clínica não muda a outra, e valor desconhecido vira o original', function () {
    $this->conta->update(['mapa_rosto' => 'ilustrado']);
    $outra = criarConta('Outra');

    expect(comoConta($outra, fn () => RostoAnatomico::rostoDaClinica()))->toBe('foto')
        ->and(comoConta($this->conta, fn () => RostoAnatomico::rostoDaClinica()))->toBe('ilustrado')
        ->and(RostoAnatomico::caminhoFoto('m', '../x'))->toBe('img/mapa/rosto-m.jpg');
});

it('a tela mostra as duas opções ao administrador', function () {
    $this->actingAs($this->user)->get('/configurar-mapa')->assertOk()->assertSee('Rostos originais')->assertSee('Rostos novos');
});

it('a recepção não configura os rostos', function () {
    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Recepcao))->get('/configurar-mapa')->assertForbidden();
});

it('os rostos novos existem na mesma proporção do mapa', function (string $s) {
    [$l, $a] = getimagesize(public_path(RostoAnatomico::caminhoFoto($s, 'ilustrado')));

    expect($l)->toBeGreaterThanOrEqual(800)->and($a / $l)->toEqualWithDelta(RostoAnatomico::ALTURA / RostoAnatomico::LARGURA, 0.005);
})->with(['f', 'm']);
