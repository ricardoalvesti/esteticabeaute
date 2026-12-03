<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Fichas\ModelosPadrao;
use App\Domain\Fichas\TipoPlano;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;

require_once __DIR__.'/../Support.php';

function modelo($conta, string $chave): FichaModelo
{
    return comoConta($conta, fn () => FichaModelo::where('chave', $chave)->firstOrFail());
}

it('cria os três modelos para uma clínica nova, sem repetir', function () {
    $c = criarConta();
    ModelosPadrao::criarPara($c);

    comoConta($c, fn () => expect(FichaModelo::pluck('chave')->sort()->values()->all())
        ->toBe(['acido_hialuronico', 'bioestimulador', 'toxina']));
});

it('monta perguntas, plano e opções de cada modelo', function () {
    $c = criarConta();
    $toxina = modelo($c, 'toxina');
    $acido = modelo($c, 'acido_hialuronico');
    $bio = modelo($c, 'bioestimulador');

    expect($toxina->tipo_plano)->toBe(TipoPlano::Unidades)
        ->and($toxina->conjunto_regioes)->toBe('toxina')
        ->and(collect($toxina->perguntas)->firstWhere('id', 'neuromuscular')['alerta'])->toBeTrue()
        ->and(collect($toxina->perguntas)->pluck('id')->all())->toContain('gestante', 'aminoglicosideo', 'alergias', 'queixa')
        ->and($toxina->termo_produto)->not->toBeEmpty()
        ->and($acido->tipo_plano)->toBe(TipoPlano::Volume)
        ->and($bio->tipo_plano)->toBe(TipoPlano::Sessoes)
        ->and($bio->sessoes_padrao)->toBe(3)
        ->and($bio->opcoes)->toHaveCount(2)
        ->and($bio->termo_paciente)->toContain('{opcao_descricao}')
        ->and($bio->termo_produto)->toBeNull()
        ->and($bio->termo_profissional)->toContain('{procedimento}')
        ->and($bio->termo_revogacao)->toContain('{data_assinatura}')
        ->and($bio->produtos)->toBe([]);
});

it('não cita marca nem fabricante em nenhum texto', function () {
    $c = criarConta();
    $tudo = comoConta($c, fn () => FichaModelo::all()->toJson(JSON_UNESCAPED_UNICODE));

    expect(mb_strtolower($tudo))->not->toContain('rennova')->not->toContain('elleva')->not->toContain('diamond');
});

it('liga os procedimentos já cadastrados pelo nome', function () {
    $c = criarConta();
    $p = comoConta($c, fn () => Procedimento::create(['nome' => 'Toxina Botulínica']));
    $outro = comoConta($c, fn () => Procedimento::create(['nome' => 'Limpeza de pele']));

    ModelosPadrao::criarPara($c);

    comoConta($c, function () use ($p, $outro, $c) {
        expect($p->fresh()->ficha_modelo_id)->toBe(FichaModelo::where('chave', 'toxina')->value('id'))
            ->and($outro->fresh()->ficha_modelo_id)->toBeNull();
    });
});

it('uma clínica não vê modelos nem fichas de outra', function () {
    $a = criarConta('Clínica A');
    $b = criarConta('Clínica B');
    $m = modelo($a, 'toxina');
    $f = comoConta($a, function () use ($m) {
        $p = Paciente::create(['nome' => 'Ana']);

        return Ficha::create(['paciente_id' => $p->id, 'ficha_modelo_id' => $m->id, 'copia_modelo' => $m->copia(), 'respostas' => [], 'alertas' => []]);
    });

    comoConta($b, fn () => expect(FichaModelo::find($m->id))->toBeNull()->and(Ficha::find($f->id))->toBeNull());
    app(ContaAtual::class)->limpar();
    expect(Ficha::find($f->id))->toBeNull();
});
