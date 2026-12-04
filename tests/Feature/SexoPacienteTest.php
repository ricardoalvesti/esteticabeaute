<?php

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Filament\Clinica\Resources\Aplicacao\Pages\CreateMapaAplicacao;
use App\Filament\Clinica\Resources\Fichas\Pages\Aplicacao;
use App\Filament\Clinica\Resources\Pacientes\Pages\CreatePaciente;
use App\Support\Fuso;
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

function logar($teste): void
{
    $teste->actingAs($teste->user);
    app(ContaAtual::class)->definirId($teste->conta->id);
}

function fichaAssinadaDe($teste, ?string $sexo)
{
    $f = fichaPronta($teste->conta);
    comoConta($teste->conta, fn () => $f->paciente->update(['sexo' => $sexo]));

    return assinar($teste->conta, $f);
}

it('cadastra o sexo do paciente', function () {
    logar($this);

    Livewire::test(CreatePaciente::class)->fillForm(['nome' => 'Bruno Teste', 'sexo' => 'm'])->call('create')->assertHasNoFormErrors();

    expect(Paciente::where('nome', 'Bruno Teste')->value('sexo'))->toBe('m');
});

it('mapa novo usa o rosto do sexo do paciente; o salvo aceita correção', function () {
    comoConta($this->conta, function () {
        $p = Paciente::create(['nome' => 'Bruno', 'sexo' => 'm']);
        $m = MapaAplicacao::create(['paciente_id' => $p->id, 'aplicada_em' => Fuso::hoje(), 'pontos' => [], 'sexo' => 'f']);
        expect($m->sexo)->toBe('m');

        $m->update(['sexo' => 'f']);
        expect($m->fresh()->sexo)->toBe('f');

        $semSexo = Paciente::create(['nome' => 'Sem']);
        expect(MapaAplicacao::create(['paciente_id' => $semSexo->id, 'aplicada_em' => Fuso::hoje(), 'pontos' => [], 'sexo' => 'm'])->sexo)->toBe('m');
    });
});

it('na ficha, os botões de rosto só aparecem sem sexo informado', function () {
    $comSexo = fichaAssinadaDe($this, 'm');
    $semSexo = fichaAssinadaDe($this, null);
    logar($this);

    Livewire::test(Aplicacao::class, ['record' => $comSexo->id])->assertSet('data.sexo', 'm')->assertDontSeeHtml('aria-label="Desenho"');
    Livewire::test(Aplicacao::class, ['record' => $semSexo->id])->assertSet('data.sexo', 'f')->assertSeeHtml('aria-label="Desenho"');

    FichaFluxo::registrarAplicacao($comSexo, ['pontos' => []], $this->user);
    Livewire::test(Aplicacao::class, ['record' => $comSexo->id])->assertSeeHtml('aria-label="Desenho"');
});

it('no mapa avulso, escolher o paciente troca o rosto', function () {
    logar($this);
    $homem = Paciente::create(['nome' => 'Bruno', 'sexo' => 'm']);
    $mulher = Paciente::create(['nome' => 'Bia', 'sexo' => 'f']);

    Livewire::test(CreateMapaAplicacao::class)
        ->fillForm(['paciente_id' => $homem->id])->assertSet('data.sexo', 'm')->assertDontSeeHtml('aria-label="Desenho"')
        ->fillForm(['paciente_id' => $mulher->id])->assertSet('data.sexo', 'f');
});

it('o PDF em branco mostra um rosto com sexo informado e dois sem', function (?string $sexo, int $rostos) {
    $f = fichaAssinadaDe($this, $sexo);

    $html = comoConta($this->conta, fn () => view('pdf.ficha', ['ficha' => $f->fresh()])->render());

    expect(substr_count($html, 'class="face"><image'))->toBe($rostos);
})->with([['m', 1], ['f', 1], [null, 2]]);
