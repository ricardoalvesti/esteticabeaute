<?php

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Contas\ContaAtual;
use App\Domain\Exames\Models\SolicitacaoExame;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Suplementacao\Models\IndicacaoSuplementacao;
use App\Filament\Clinica\Resources\Equipe\Pages\EditEquipe;
use App\Support\Fuso;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
});

it('monta o documento só com o que estiver preenchido', function (?string $conselho, ?string $numero, ?string $cpf, ?string $esperado) {
    $this->user->forceFill(['conselho' => $conselho, 'conselho_numero' => $numero, 'cpf' => $cpf]);

    expect($this->user->documento())->toBe($esperado);
})->with([
    'tudo' => ['CRBM', '1234', '52998224725', 'CRBM 1234 · CPF 529.982.247-25'],
    'só conselho' => ['CRBM', '1234', null, 'CRBM 1234'],
    'só CPF' => [null, null, '529.982.247-25', 'CPF 529.982.247-25'],
    'nada' => [null, null, null, null],
]);

it('finalizar copia o CPF para a ficha, e mudar o cadastro depois não a altera', function () {
    $this->user->update(['cpf' => '529.982.247-25']);
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($f) {
        FichaFluxo::registrarAplicacao($f, ['pontos' => []], $this->user);
        FichaFluxo::finalizar($f, $this->user, assinaturaPng(), 'CRBM', '1234');
        $this->user->update(['cpf' => null]);

        expect($f->fresh()->documentoProfissional())->toBe('CRBM 1234 · CPF 529.982.247-25')
            ->and(view('pdf.ficha', ['ficha' => $f->fresh()])->render())->toContain('CRBM 1234 · CPF 529.982.247-25');
    });
});

it('ficha finalizada sem CPF não ganha CPF depois', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($f) {
        FichaFluxo::registrarAplicacao($f, ['pontos' => []], $this->user);
        FichaFluxo::finalizar($f, $this->user, assinaturaPng(), 'CRBM', '1');
        $this->user->update(['cpf' => '529.982.247-25']);

        expect($f->fresh()->documentoProfissional())->toBe('CRBM 1');
    });
});

it('mostra o documento sob o nome no mapa, nos exames e na suplementação', function () {
    $this->user->update(['conselho' => 'CRBM', 'conselho_numero' => '777']);

    comoConta($this->conta, function () {
        $p = Paciente::create(['nome' => 'Ana']);
        $base = ['paciente_id' => $p->id, 'profissional_id' => $this->user->id];
        $mapa = MapaAplicacao::create($base + ['aplicada_em' => Fuso::hoje(), 'pontos' => []]);
        $exames = SolicitacaoExame::create($base + ['solicitada_em' => Fuso::hoje()]);
        $sup = IndicacaoSuplementacao::create($base + ['indicada_em' => Fuso::hoje()]);

        expect(view('pdf.mapa-aplicacao', ['mapa' => $mapa, 'clinica' => $this->conta])->render())->toContain('CRBM 777')
            ->and(view('pdf.solicitacao-exames', ['solicitacao' => $exames, 'clinica' => $this->conta])->render())->toContain('CRBM 777')
            ->and(view('pdf.indicacao-suplementacao', ['indicacao' => $sup, 'clinica' => $this->conta])->render())->toContain('CRBM 777');
    });
});

it('a equipe valida o CPF do profissional', function () {
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);

    Livewire::test(EditEquipe::class, ['record' => $this->user->id])
        ->fillForm(['cpf' => '111.111.111-11'])->call('save')->assertHasFormErrors(['cpf'])
        ->fillForm(['cpf' => '529.982.247-25'])->call('save')->assertHasNoFormErrors();

    expect($this->user->fresh()->cpf)->toBe('529.982.247-25');
});
