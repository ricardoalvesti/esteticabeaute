<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Fichas\Alertas;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Fichas\PermissoesFicha;
use App\Domain\Fichas\StatusFicha;
use App\Domain\Pacientes\Models\Paciente;

require_once __DIR__.'/../Support.php';

function novaFicha($conta, string $chave = 'toxina', array $paciente = []): Ficha
{
    $user = criarUsuario($conta);

    return comoConta($conta, function () use ($chave, $paciente, $user) {
        $p = Paciente::create($paciente + ['nome' => 'Ana Teste', 'data_nascimento' => '1990-01-01']);

        return FichaFluxo::criar($p, FichaModelo::where('chave', $chave)->firstOrFail(), null, $user);
    });
}

it('gera alerta para sim e para não sei', function () {
    $perguntas = [
        ['id' => 'a', 'texto' => 'Usa AAS?', 'tipo' => 'sim_nao', 'alerta' => true],
        ['id' => 'b', 'texto' => 'Está grávida?', 'tipo' => 'sim_nao', 'alerta' => true],
        ['id' => 'c', 'texto' => 'Fuma?', 'tipo' => 'sim_nao', 'alerta' => false],
    ];
    $p = new Paciente(['data_nascimento' => '1990-01-01']);

    $alertas = Alertas::calcular($perguntas, ['a' => ['v' => 'sim', 'detalhe' => '100 mg'], 'b' => ['v' => 'nao_sei'], 'c' => ['v' => 'sim']], $p);

    expect($alertas)->toBe(['Usa AAS? Sim — 100 mg', 'Confirmar: Está grávida?']);
});

it('avisa menor de 18 e idade desconhecida', function () {
    expect(Alertas::calcular([], [], new Paciente(['data_nascimento' => now()->subYears(17)])))->toBe(['Menor de 18 anos.'])
        ->and(Alertas::calcular([], [], new Paciente))->toBe(['Data de nascimento não informada: confira a idade.']);
});

it('cria a ficha com a cópia do modelo e as alergias do cadastro', function () {
    $conta = criarConta();
    $f = novaFicha($conta, 'toxina', ['alergias' => 'Látex', 'medicamentos' => 'Anticoncepcional']);

    expect($f->status)->toBe(StatusFicha::Rascunho)
        ->and($f->copia_modelo['nome'])->toBe('Toxina botulínica')
        ->and($f->respostas['alergias']['v'])->toBe('Látex')
        ->and($f->respostas['medicamentos']['v'])->toBe('Anticoncepcional');
});

it('salva respostas, ignora pergunta inexistente e recalcula alertas', function () {
    $conta = criarConta();
    $f = novaFicha($conta);

    $f = comoConta($conta, fn () => FichaFluxo::salvarRespostas($f, [
        'gestante' => ['v' => 'sim', 'detalhe' => ''],
        'inventada' => ['v' => 'sim'],
        'fuma' => ['v' => 'talvez'],
        'queixa' => ['v' => str_repeat('a', 1500)],
    ], null, ['nome' => ' Produto X ', 'lote' => 'L1', 'validade' => '08/2027']));

    expect($f->respostas)->not->toHaveKey('inventada')->not->toHaveKey('fuma')
        ->and(mb_strlen($f->respostas['queixa']['v']))->toBe(1000)
        ->and($f->alertas)->toBe(['Está grávida ou amamentando? Sim'])
        ->and($f->produto_informado)->toBe(['nome' => 'Produto X', 'lote' => 'L1', 'validade' => '08/2027']);
});

it('só aceita opção que existe no modelo', function () {
    $conta = criarConta();
    $f = novaFicha($conta, 'bioestimulador');

    $f = comoConta($conta, fn () => FichaFluxo::salvarRespostas($f, [], 'Outra coisa', null));
    expect($f->opcao)->toBeNull();

    $f = comoConta($conta, fn () => FichaFluxo::salvarRespostas($f, [], 'Hidroxiapatita de cálcio (CaHA)', null));
    expect($f->opcao)->toBe('Hidroxiapatita de cálcio (CaHA)');
});

it('ficha assinada não muda nem é excluída', function () {
    $conta = criarConta();
    $f = novaFicha($conta);

    comoConta($conta, function () use ($f) {
        $f->update(['status' => StatusFicha::Assinada, 'assinada_em' => now()]);

        expect(fn () => $f->fresh()->update(['respostas' => ['gestante' => ['v' => 'nao']]]))->toThrow(FichaTravada::class)
            ->and(fn () => $f->fresh()->update(['status' => StatusFicha::Rascunho]))->toThrow(FichaTravada::class)
            ->and(fn () => $f->fresh()->delete())->toThrow(FichaTravada::class)
            ->and(fn () => FichaFluxo::salvarRespostas($f->fresh(), [], null, null))->toThrow(FichaTravada::class);
    });
});

it('recepção só atende quando a clínica liga, e nunca aplica', function () {
    $conta = criarConta();
    $recepcao = criarUsuario($conta, PapelUsuario::Recepcao);
    $profissional = criarUsuario($conta, PapelUsuario::Profissional);

    expect(PermissoesFicha::atende($recepcao))->toBeFalse()
        ->and(PermissoesFicha::atende($profissional))->toBeTrue()
        ->and(PermissoesFicha::aplica($profissional))->toBeTrue();

    $conta->update(['fichas_recepcao_preenche' => true]);

    expect(PermissoesFicha::atende($recepcao->fresh()))->toBeTrue()
        ->and(PermissoesFicha::aplica($recepcao->fresh()))->toBeFalse();
});
