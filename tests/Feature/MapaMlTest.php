<?php

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Contas\ContaAtual;
use App\Domain\Pacientes\Models\Paciente;
use App\Filament\Clinica\Resources\Aplicacao\MapaAplicacaoResource;
use App\Filament\Clinica\Resources\Aplicacao\Pages\CreateMapaAplicacao;
use Filament\Facades\Filament;
use Livewire\Livewire;

require_once __DIR__.'/../Support.php';

beforeEach(function () {
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->paciente = Paciente::create(['nome' => 'Ana']);
});

it('cria um mapa avulso em mL, sem diluição de toxina', function () {
    Livewire::test(CreateMapaAplicacao::class)
        ->fillForm(['paciente_id' => $this->paciente->id, 'frasco_unidades' => 100, 'diluente_ml' => 2])
        ->set('data.unidade', 'mL')
        ->set('data.pontos', [['id' => 'a', 'v' => 'f', 'x' => 80, 'y' => 84, 'u' => 0.3]])
        ->call('create')->assertHasNoFormErrors();

    $m = MapaAplicacao::latest('id')->first();
    expect($m->unidade)->toBe('mL')->and($m->totalFormatado())->toBe('0,3 mL')
        ->and($m->frasco_unidades)->toBeNull()->and($m->diluente_ml)->toBeNull()
        ->and(view('pdf.mapa-aplicacao', ['mapa' => $m, 'clinica' => $this->conta])->render())->toContain('0,3 mL');
});

it('repetir o último mapa traz a unidade', function () {
    MapaAplicacao::create(['paciente_id' => $this->paciente->id, 'aplicada_em' => \App\Support\Fuso::hoje(), 'unidade' => 'mL', 'pontos' => []]);

    expect(MapaAplicacaoResource::ultimoDoPaciente($this->paciente->id)?->unidade)->toBe('mL');

    Livewire::withQueryParams(['paciente' => $this->paciente->id, 'repetir' => 1])
        ->test(CreateMapaAplicacao::class)->assertSet('data.unidade', 'mL');
});
