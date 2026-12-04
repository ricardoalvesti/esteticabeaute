<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Filament\Clinica\Resources\Fichas\Pages\Anamnese;
use App\Filament\Clinica\Resources\Fichas\Pages\CreateFicha;
use App\Support\Fuso;
use Filament\Facades\Filament;
use Livewire\Livewire;

require_once __DIR__.'/../Support.php';

beforeEach(function () {
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->paciente = comoConta($this->conta, fn () => Paciente::create(['nome' => 'Ana Teste', 'data_nascimento' => '1990-01-01']));
    $this->ficha = comoConta($this->conta, fn () => FichaFluxo::criar($this->paciente, FichaModelo::where('chave', 'toxina')->first(), null, $this->user));
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
});

function entrar($teste, $user): void
{
    $teste->actingAs($user);
    app(ContaAtual::class)->definirId($user->conta_id);
}

it('abre as telas da ficha', function () {
    $this->actingAs($this->user)->get('/fichas')->assertOk()->assertSee('Ana Teste');
    $this->actingAs($this->user)->get("/fichas/{$this->ficha->id}")->assertOk();
    $this->actingAs($this->user)->get("/fichas/{$this->ficha->id}/anamnese")->assertOk()->assertSee('Está grávida ou amamentando?');
    $this->actingAs($this->user)->get("/pacientes/{$this->paciente->id}")->assertOk()->assertSee('Fichas');
});

it('recepção só entra nas fichas quando a clínica liga', function () {
    $recepcao = criarUsuario($this->conta, PapelUsuario::Recepcao);

    $this->actingAs($recepcao)->get('/fichas')->assertForbidden();
    $this->actingAs($recepcao)->get("/fichas/{$this->ficha->id}/anamnese")->assertForbidden();
    $this->actingAs($recepcao)->get('/configurar-fichas')->assertForbidden();

    $this->conta->update(['fichas_recepcao_preenche' => true]);

    $this->actingAs($recepcao->fresh())->get('/fichas')->assertOk();
});

it('não mostra ficha de outra clínica', function () {
    $outra = criarUsuario(criarConta('Outra'));

    $this->actingAs($outra)->get("/fichas/{$this->ficha->id}")->assertNotFound();
});

it('salva sozinha cada resposta e mostra o alerta', function () {
    entrar($this, $this->user);

    Livewire::test(Anamnese::class, ['record' => $this->ficha->id])
        ->set('data.respostas.gestante.v', 'sim')
        ->assertSee('Está grávida ou amamentando? Sim');

    expect(Ficha::find($this->ficha->id)->respostas['gestante']['v'])->toBe('sim');
});

it('já sugere o modelo do procedimento do atendimento', function () {
    entrar($this, $this->user);
    $modelo = FichaModelo::where('chave', 'acido_hialuronico')->first();
    $proc = Procedimento::create(['nome' => 'Preenchimento', 'ficha_modelo_id' => $modelo->id]);
    $at = Atendimento::create(['paciente_id' => $this->paciente->id, 'procedimento_id' => $proc->id, 'data_hora' => Fuso::agora()]);

    Livewire::withQueryParams(['atendimento' => $at->id])->test(CreateFicha::class)
        ->assertFormSet(['paciente_id' => $this->paciente->id, 'ficha_modelo_id' => $modelo->id])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Ficha::where('atendimento_id', $at->id)->value('ficha_modelo_id'))->toBe($modelo->id);
});
