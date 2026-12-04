<?php

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Filament\Clinica\Resources\Fichas\Pages\Anamnese;
use App\Filament\Clinica\Resources\Pacientes\Pages\CreatePaciente;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    $this->travelTo(Carbon::parse('2026-06-15 10:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
});

it('calcula a idade nas bordas do aniversário', function (?string $nascimento, ?string $em, ?string $esperado) {
    $p = new Paciente(['data_nascimento' => $nascimento]);

    expect($p->idadeTexto($em ? Carbon::parse($em) : null))->toBe($esperado);
})->with([
    'véspera' => ['1990-06-16', null, '35 anos'],
    'no dia' => ['1990-06-15', null, '36 anos'],
    'um ano' => ['2025-01-01', null, '1 ano'],
    'em outra data' => ['1990-01-01', '2000-01-01', '10 anos'],
    'sem nascimento' => [null, null, null],
    'nascido depois da data' => ['2020-01-01', '2019-01-01', null],
]);

it('documentos mostram a idade na data do documento', function () {
    $f = assinar($this->conta, fichaPronta($this->conta)); // nascimento 1990-01-01, assinada em 2026
    $mapa = comoConta($this->conta, fn () => MapaAplicacao::create(['paciente_id' => $f->paciente_id, 'aplicada_em' => '2020-03-01', 'pontos' => []]));
    $this->travel(2)->years();

    comoConta($this->conta, function () use ($f, $mapa) {
        expect(view('pdf.ficha', ['ficha' => $f->fresh()])->render())->toContain('36 anos')->not->toContain('38 anos')
            ->and(view('pdf.mapa-aplicacao', ['mapa' => $mapa->fresh(), 'clinica' => $this->conta])->render())->toContain('30 anos');
    });
});

it('mostra a idade no cadastro, ao escolher a data, e na ficha', function () {
    $f = fichaPronta($this->conta);
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);

    Livewire::test(CreatePaciente::class)->fillForm(['data_nascimento' => '2000-01-01'])->assertSee('Idade: 26 anos');
    Livewire::test(Anamnese::class, ['record' => $f->id])->assertSee('36 anos');
    $this->get("/fichas/{$f->id}")->assertOk()->assertSee('36 anos');
    $this->get("/pacientes/{$f->paciente_id}")->assertOk()->assertSee('36 anos');
    // Por último: a tela do termo trava o aparelho para o paciente.
    $this->get("/fichas/{$f->id}/termo-do-paciente")->assertOk()->assertSee('36 anos');
});
