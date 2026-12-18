<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\FichaModelo;
use App\Filament\Clinica\Resources\Fichas\Pages\Aplicacao;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
});

function fichaComRastreio($teste, bool $ligado)
{
    comoConta($teste->conta, fn () => FichaModelo::where('chave', 'toxina')->first()->update(['usa_rastreio' => $ligado]));

    return assinar($teste->conta, fichaPronta($teste->conta));
}

function aplicar($teste, $ficha, array $rastreio = [])
{
    return comoConta($teste->conta, fn () => FichaFluxo::registrarAplicacao($ficha, ['pontos' => [], 'rastreio' => $rastreio], $teste->user));
}

function pdfDaFicha($teste, $ficha): string
{
    return comoConta($teste->conta, fn () => view('pdf.ficha', ['ficha' => $ficha->fresh()])->render());
}

const ETIQUETA = ['etiquetas' => [['produto' => 'Rastreado X', 'lote' => 'L9', 'validade' => '08/2027']]];

it('segue o modelo, e a ficha pode ligar ou desligar', function () {
    $desligada = fichaComRastreio($this, false);

    comoConta($this->conta, function () use ($desligada) {
        $m = FichaFluxo::registrarAplicacao($desligada, ['pontos' => []], $this->user);
        expect($m->usaRastreio())->toBeFalse();

        $m = FichaFluxo::registrarAplicacao($desligada, ['pontos' => [], 'rastreio' => ['mostrar' => true] + ETIQUETA], $this->user);
        expect($m->usaRastreio())->toBeTrue();
    });
});

it('desligar guarda o que foi digitado, mas tira do PDF', function () {
    $f = fichaComRastreio($this, true);

    aplicar($this, $f, ETIQUETA);
    expect(pdfDaFicha($this, $f))->toContain('Rastreado X');

    $m = aplicar($this, $f, ['mostrar' => false] + ETIQUETA);
    expect($m->rastreio['etiquetas'][0]['produto'])->toBe('Rastreado X')
        ->and(pdfDaFicha($this, $f))->not->toContain('Rastreado X')->not->toContain('class="etq"')
        ->and(comoConta($this->conta, fn () => view('pdf.mapa-aplicacao', ['mapa' => $m->fresh(), 'clinica' => $this->conta])->render()))->not->toContain('Rastreado X');
});

it('ficha antiga em U, sem a configuração e sem etiquetas, não ganha quadros no PDF', function () {
    $f = fichaPronta($this->conta);
    comoConta($this->conta, function () use ($f) {
        $copia = $f->copia_modelo;
        unset($copia['usa_rastreio']);
        $f->update(['copia_modelo' => $copia]);
    });
    $f = assinar($this->conta, $f);

    aplicar($this, $f);
    expect(pdfDaFicha($this, $f))->not->toContain('class="etq"');

    aplicar($this, $f, ETIQUETA);
    expect(pdfDaFicha($this, $f))->toContain('Rastreado X');
});

it('a foto do lote fica em cada etiqueta e some com o rastreio desligado', function () {
    $f = fichaComRastreio($this, true);
    aplicar($this, $f);
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);

    Livewire::test(Aplicacao::class, ['record' => $f->id])->assertSee('Foto do lote')->assertSee('Informar rastreio do produto');

    aplicar($this, $f, ['mostrar' => false]);
    // Desligado, o grupo fica escondido na tela (x-show) e fora do PDF.
    expect($f->mapas()->first()->usaRastreio())->toBeFalse();
});
