<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Mensagens\Models\MensagemPronta;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Relatorios\Relatorio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../RelatorioSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->ana = profissional($this->conta);
    $this->paciente = fn (string $nome, array $dados = []) => Paciente::create($dados + ['nome' => $nome, 'telefone' => '85988112233']);
    $this->nomes = fn (string $chave) => relatorio($chave, $this->user)->linhas->pluck('paciente')->all();
    $this->pode = fn (string $chave) => array_map(fn ($p) => Relatorio::from($chave)->definicao()->pode(criarUsuario($this->conta, $p)), PapelUsuario::cases());
    $this->consultas = function (string $chave) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        relatorio($chave, $this->user);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
});

it('faltas: só quem faltou ou cancelou no período, com a parte da agenda', function () {
    atendido($this->ana, '2026-12-01 00:00', ['status' => 'faltou']);
    atendido($this->ana, '2026-12-31 23:30', ['status' => 'cancelado']);
    atendido($this->ana, '2026-11-30 23:59', ['status' => 'faltou']);
    atendido($this->ana, '2026-12-05 09:00');
    atendido($this->ana, '2026-12-28 09:00', ['status' => 'agendado']);
    $d = relatorio('faltas', $this->user);

    expect($d->linhas->pluck('situacao')->all())->toBe(['Cancelado', 'Faltou'])
        ->and($d->resumo)->toBe([['Faltas', '1'], ['Cancelamentos', '1'], ['Da agenda do período', '50%']]);
});

it('faltas: a porcentagem segue o profissional escolhido e some na busca', function () {
    $duda = profissional($this->conta);
    atendido($this->ana, dados: ['status' => 'faltou']);
    atendido($duda);
    atendido($duda, dados: ['status' => 'faltou']);

    expect(relatorio('faltas', $this->user, profissional: $this->ana->id)->resumo[2])->toBe(['Da agenda do período', '100%'])
        ->and(relatorio('faltas', $this->ana, profissional: $duda->id)->linhas)->toHaveCount(1)
        ->and(relatorio('faltas', $this->ana)->resumo[2][1])->toBe('100%')
        ->and(relatorio('faltas', $this->user, busca: 'bia')->resumo)->toBe([['Faltas', '2'], ['Cancelamentos', '0']])
        ->and(relatorio('faltas', $this->user, '2026-10-01', '2026-10-31')->resumo[2][1])->toBe('0%');
});

it('não voltaram: entra quem completou seis meses e nada tem marcado', function () {
    $visita = fn (string $nome, string $quando, array $dados = []) => atendido($this->ana, $quando, $dados + ['paciente_id' => Paciente::firstOrCreate(['nome' => $nome])->id]);
    $visita('No limite', '2026-06-21 23:30');
    $visita('Ainda não', '2026-06-22 00:00');
    $visita('Antiga', '2026-01-10 09:00');
    $visita('Voltou', '2026-01-10 09:00');
    $visita('Voltou', '2026-12-01 09:00');
    $visita('Marcou', '2026-01-10 09:00');
    $visita('Marcou', '2026-12-21 08:00', ['status' => 'agendado']);
    $visita('Faltou depois', '2026-02-10 09:00');
    $visita('Faltou depois', '2026-11-10 09:00', ['status' => 'faltou']);
    $visita('Só faltou', '2026-01-10 09:00', ['status' => 'faltou']);
    $visita('Inativa', '2026-01-10 09:00')->paciente->update(['ativo' => false]);
    $visita('Excluída', '2026-01-10 09:00')->paciente->delete();
    ($this->paciente)('Nunca veio');

    expect(($this->nomes)('nao-voltaram'))->toBe(['Antiga', 'Faltou depois', 'No limite'])
        ->and(relatorio('nao-voltaram', $this->user)->resumo)->toBe([['Pacientes', '3']]);
});

it('não voltaram: conta dias de visita e o que o paciente já pagou', function () {
    $bia = ($this->paciente)('Bia Fictícia');
    $um = atendido($this->ana, '2026-01-10 09:00', ['paciente_id' => $bia->id]);
    atendido($this->ana, '2026-01-10 10:00', ['paciente_id' => $bia->id]);
    $ultima = atendido($this->ana, '2026-02-10 09:00', ['paciente_id' => $bia->id]);
    cobrar($this->user, $um, 10000);
    cobrar($this->user, $ultima, 7000, ['condicao' => 'depois', 'primeiro_vencimento' => Carbon::parse('2026-12-30')]);
    VendaFluxo::estornar(cobrar($this->user, atendido($this->ana, '2026-02-10 08:00', ['paciente_id' => $bia->id]), 5000)->recebimentos()->first(), $this->user, 'Engano');

    expect(relatorio('nao-voltaram', $this->user)->linhas->sole())
        ->toMatchArray(['visitas' => 2, 'gasto' => 10000, 'procedimento' => $ultima->procedimento->nome]);
});

it('não voltaram: sem financeiro não mostra valor', function () {
    atendido($this->ana, '2026-01-10 09:00');
    semFinanceiro($this->conta);
    $d = relatorio('nao-voltaram', $this->user->fresh());

    expect(colunasDe($d))->not->toContain('gasto')->and($d->linhas->sole())->not->toHaveKey('gasto');
});

it('aniversariantes: o mês inteiro, por dia, só pacientes ativos', function () {
    $nasceu = fn (string $nome, ?string $em) => ($this->paciente)($nome, ['data_nascimento' => $em]);
    $nasceu('Dia trinta', '1990-12-30');
    $nasceu('Dia dois', '2001-12-02');
    $nasceu('Hoje', '1980-12-21');
    $nasceu('Outro mês', '1980-11-21');
    $nasceu('Sem data', null);
    $nasceu('Inativa', '1980-12-10')->update(['ativo' => false]);
    $nasceu('Excluída', '1980-12-10')->delete();
    atendido($this->ana, '2026-03-05 09:00', ['paciente_id' => Paciente::where('nome', 'Hoje')->value('id')]);
    atendido($this->ana, '2026-04-05 09:00', ['paciente_id' => Paciente::where('nome', 'Hoje')->value('id'), 'status' => 'faltou']);
    $d = relatorio('aniversariantes', $this->user);

    expect($d->linhas->map(fn ($l) => [$l['paciente'], $l['dia'], $l['ultima']?->toDateString()])->all())
        ->toBe([['Dia dois', '02/12', null], ['Hoje', '21/12', '2026-03-05'], ['Dia trinta', '30/12', null]])
        ->and($d->resumo)->toBe([['No mês', '3'], ['Ainda este mês', '2']]);
});

it('aniversariantes: o mês é o do relógio da clínica', function () {
    ($this->paciente)('De dezembro', ['data_nascimento' => '1990-12-31']);
    $this->travelTo(Carbon::parse('2027-01-01 01:00')); // ainda 31/12 no Brasil

    expect(($this->nomes)('aniversariantes'))->toBe(['De dezembro']);
});

it('aniversariantes: o WhatsApp leva os parabéns com o primeiro nome', function () {
    ($this->paciente)('Bia Fictícia', ['data_nascimento' => '1990-12-30']);

    expect(rawurldecode(relatorio('aniversariantes', $this->user)->linhas->sole()['whatsapp']))
        ->toStartWith('https://wa.me/5585988112233?text=')->toContain('Bia')->toContain('Clínica Teste')->not->toContain('Fictícia');
});

it('não consultam o banco por linha', function (string $chave) {
    MensagemPronta::create(['nome' => 'Volte', 'tipo' => 'retorno', 'texto' => 'Oi {paciente}, {clinica}']);
    $criar = function () {
        $id = ($this->paciente)('Bia', ['data_nascimento' => '1990-12-30'])->id;
        atendido($this->ana, '2026-01-10 09:00', ['paciente_id' => $id]);
        atendido($this->ana, '2026-12-10 09:00', ['status' => 'faltou', 'paciente_id' => $id]);
    };
    $criar();
    ($this->consultas)($chave);
    $antes = ($this->consultas)($chave);
    foreach (range(1, 5) as $_) {
        $criar();
    }

    expect(($this->consultas)($chave))->toBe($antes);
})->with(['faltas', 'nao-voltaram', 'aniversariantes']);

it('cada papel abre o que pode', function () {
    // Ordem dos papéis: administrador, profissional, recepção.
    expect(($this->pode)('faltas'))->toBe([true, true, true])
        ->and(($this->pode)('nao-voltaram'))->toBe([true, false, true])
        ->and(($this->pode)('aniversariantes'))->toBe([true, false, true]);
});
