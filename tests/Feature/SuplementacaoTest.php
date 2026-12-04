<?php

use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Suplementacao\Models\IndicacaoSuplementacao;
use App\Domain\Suplementacao\Models\Sintoma;
use App\Domain\Suplementacao\Models\Suplemento;
use App\Filament\Clinica\Resources\Suplementacao\Pages\CreateIndicacaoSuplementacao;
use App\Support\Fuso;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

require_once __DIR__.'/../Support.php';

it('carrega sugestões de sintomas e suplementos sem duplicar', function () {
    $conta = criarConta();

    $a = comoConta($conta, fn () => Sintoma::carregarSugestoes());
    $b = comoConta($conta, fn () => Sintoma::carregarSugestoes());

    expect($a)->toBe(count(Sintoma::SUGESTOES))->and($b)->toBe(0)
        ->and(comoConta($conta, fn () => Sintoma::where('nome', 'Queda de cabelo')->first()->suplementos->pluck('nome')->sort()->values()->all()))
        ->toBe(['Biotina', 'Ferro', 'Zinco']);
});

it('sugere só suplementos ativos associados aos sintomas', function () {
    $conta = criarConta();

    [$ids, $inativoId] = comoConta($conta, function () {
        $s = Sintoma::create(['nome' => 'Cansaço']);
        $ativo = Suplemento::create(['nome' => 'B12']);
        $inativo = Suplemento::create(['nome' => 'Antigo', 'ativo' => false]);
        $s->suplementos()->attach([$ativo->id, $inativo->id]);

        return [IndicacaoSuplementacao::sugestoesPara([$s->id]), $inativo->id];
    });

    expect($ids)->toHaveCount(1)->and($ids)->not->toContain($inativoId)
        ->and(comoConta($conta, fn () => IndicacaoSuplementacao::sugestoesPara([])))->toBe([]);
});

it('não sugere a partir de sintomas de outra clínica', function () {
    $a = criarConta('A');
    $b = criarConta('B');
    $sintomaDeB = comoConta($b, function () {
        $s = Sintoma::create(['nome' => 'Segredo']);
        $s->suplementos()->attach(Suplemento::create(['nome' => 'X'])->id);

        return $s->id;
    });

    expect(comoConta($a, fn () => IndicacaoSuplementacao::sugestoesPara([$sintomaDeB])))->toBe([]);
});

it('carrega as telas de suplementação', function (string $url) {
    $this->actingAs(criarUsuario(criarConta()))->get($url)->assertOk();
})->with(['/sintomas', '/sintomas/novo', '/suplementos', '/suplementos/novo', '/suplementacao', '/suplementacao/novo']);

it('preenche os suplementos sugeridos ao marcar sintomas e salva a indicação', function () {
    $conta = criarConta();
    $user = criarUsuario($conta);

    [$paciente, $sintoma, $suplemento] = comoConta($conta, function () {
        $s = Sintoma::create(['nome' => 'Cansaço']);
        $sup = Suplemento::create(['nome' => 'Vitamina B12']);
        $s->suplementos()->attach($sup->id);

        return [Paciente::create(['nome' => 'Marina']), $s, $sup];
    });

    $this->actingAs($user);
    app(\App\Domain\Contas\ContaAtual::class)->definir($conta);

    $componente = Livewire::test(CreateIndicacaoSuplementacao::class)
        ->set('data.paciente_id', $paciente->id)
        ->set('data.sintomas', [$sintoma->id]);

    expect(collect($componente->get('data.itens'))->pluck('suplemento_id')->all())->toBe([$suplemento->id]);

    $componente->call('create')->assertHasNoFormErrors();

    $indicacao = comoConta($conta, fn () => IndicacaoSuplementacao::with('itens', 'sintomas')->first());
    expect($indicacao->itens)->toHaveCount(1)->and($indicacao->sintomas)->toHaveCount(1);
});

it('gera o PDF da indicação e isola entre clínicas', function () {
    Http::fake(['*' => Http::response('%PDF-1.4 fake', 200)]);
    $dona = criarConta('Dona');

    $indicacao = comoConta($dona, function () {
        $p = Paciente::create(['nome' => 'Marina']);
        $i = IndicacaoSuplementacao::create(['paciente_id' => $p->id, 'indicada_em' => Fuso::hoje()]);
        $i->itens()->create(['suplemento_id' => Suplemento::create(['nome' => 'Zinco'])->id, 'posologia' => '1 ao dia']);

        return $i;
    });

    $this->actingAs(criarUsuario($dona))->get("/suplementacao/{$indicacao->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs(criarUsuario(criarConta('Outra')))->get("/suplementacao/{$indicacao->id}/pdf")->assertNotFound();
});
