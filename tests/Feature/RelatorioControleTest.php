<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\PacoteFluxo;
use App\Domain\Financeiro\Resultado;
use App\Domain\Financeiro\VendaFluxo;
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
    $this->pode = fn (string $chave) => array_map(fn ($p) => Relatorio::from($chave)->definicao()->pode(criarUsuario($this->conta, $p)), PapelUsuario::cases());
    $this->pontos = fn (int ...$us) => collect($us)->map(fn ($u, $i) => ['id' => (string) $i, 'x' => 90 + $i * 10, 'y' => 60, 'r' => $i + 1, 'u' => $u])->all();
    $this->mapa = fn (array $dados = []) => MapaAplicacao::create($dados + ['paciente_id' => Paciente::firstOrCreate(['nome' => 'Bia Fictícia'])->id,
        'aplicada_em' => '2026-12-10', 'pontos' => ($this->pontos)(25, 15)]);
    $this->lotes = fn () => relatorio('lotes', $this->user)->linhas->map(fn ($l) => [$l['produto'], $l['lote'], $l['validade'], $l['quantidade']])->all();
});

it('recebimentos: o que entrou no período, igual ao Resultado', function () {
    forma('Pix')->update(['taxa_percentual' => '1.50']);
    vender($this->user, 10000);
    vender($this->user, 3333);
    $estornada = vender($this->user, 5000);
    VendaFluxo::estornar($estornada->recebimentos()->first(), $this->user, 'Engano');
    vender($this->user, 7000, ['condicao' => 'depois', 'primeiro_vencimento' => Carbon::parse('2026-12-30')]);
    $this->travelTo(Carbon::parse('2026-11-30 15:00'));
    vender($this->user, 9000);
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));

    $d = relatorio('recebimentos', $this->user);
    $r = Resultado::de(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));

    expect($d->linhas)->toHaveCount(2)
        ->and($d->linhas[0])->toMatchArray(['paciente' => 'Marina Fictícia', 'forma' => 'Pix', 'valor' => 3333, 'taxa' => 50, 'liquido' => 3283])
        ->and($d->totais())->toBe(['valor' => $r['recebido'], 'taxa' => $r['taxas'], 'liquido' => $r['recebido'] - $r['taxas']])
        ->and($d->resumo)->toBe([['Recebido', 'R$ 133,33'], ['Taxas', 'R$ 2,00'], ['Líquido', 'R$ 131,33']]);
});

it('pacotes: só os que têm sessão a usar, do que vence antes', function () {
    $semValidade = pacoteVendido($this->user, 3);
    $depois = pacoteVendido($this->user, 10, pacote: ['validade_meses' => 6]);
    $vencido = pacoteVendido($this->user, 2, pacote: ['validade_meses' => 1]);
    $vencido->update(['vence_em' => '2026-12-20']);
    $hoje = pacoteVendido($this->user, 1, pacote: ['validade_meses' => 1]);
    $hoje->update(['vence_em' => '2026-12-21']);
    atendido($this->ana, '2026-12-21 09:00', ['paciente_id' => $depois->paciente_id, 'procedimento_id' => $depois->procedimento_id]);
    PacoteFluxo::encerrar(pacoteVendido($this->user), $this->user, 'Desistiu');
    VendaFluxo::cancelar(pacoteVendido($this->user, dados: ['condicao' => 'depois', 'primeiro_vencimento' => Carbon::parse('2026-12-30')])->venda, $this->user, 'Engano');
    $d = relatorio('pacotes', $this->user);

    expect($d->linhas->map(fn ($l) => [$l['pacote'], $l['situacao'], $l['sessoes'], $l['usadas'], $l['restam']])->all())->toBe([
        [$vencido->nome, 'Vencido', 2, 0, 2],
        [$hoje->nome, 'Ativo', 1, 0, 1],
        [$depois->nome, 'Ativo', 10, 1, 9],
        [$semValidade->nome, 'Ativo', 3, 0, 3],
    ])->and($d->resumo)->toBe([['Sessões a fazer', '15'], ['Em pacotes vencidos', '2']]);
});

it('lotes: etiquetas com a validade, e a quantidade de cada produto', function () {
    ($this->mapa)(['produto' => 'Toxina', 'lote' => 'T1', 'validade' => '2027-08-31']);
    ($this->mapa)(['unidade' => 'mL', 'aplicada_em' => '2026-12-09', 'pontos' => ($this->pontos)(1, 2), 'rastreio' => [
        'etiquetas' => [['produto' => 'Gel A', 'lote' => 'A1', 'validade' => '05/2027'], ['produto' => 'Gel B', 'lote' => 'B1', 'validade' => '']],
        'produtos' => [1 => 'Gel A', 2 => 'gel b'],
    ]]);

    expect(($this->lotes)())->toBe([
        ['Toxina', 'T1', '31/08/2027', '40 U'],
        ['Gel A', 'A1', '05/2027', '1 mL'],
        ['Gel B', 'B1', '', '2 mL'],
    ])->and(relatorio('lotes', $this->user)->resumo)->toBe([['Aplicações', '2'], ['Lotes diferentes', '3']]);
});

it('lotes: dois lotes do mesmo produto aparecem, sem inventar a divisão', function () {
    ($this->mapa)(['rastreio' => ['etiquetas' => [['produto' => 'Toxina', 'lote' => 'T1', 'validade' => ''], ['produto' => 'toxina', 'lote' => 'T2', 'validade' => '']]]]);

    expect(($this->lotes)())->toBe([['Toxina', 'T1', '', null], ['toxina', 'T2', '', null]]);
});

it('lotes: nunca esconde uma aplicação sem produto ou sem lote', function () {
    ($this->mapa)(['aplicada_em' => '2026-12-12']);
    ($this->mapa)(['aplicada_em' => '2026-12-11', 'produto' => 'Toxina']);
    ($this->mapa)(['aplicada_em' => '2026-12-10', 'pontos' => [], 'lote' => 'X9']);
    ($this->mapa)(['aplicada_em' => '2026-12-09', 'pontos' => []]); // nada aplicado
    $d = relatorio('lotes', $this->user);

    expect(($this->lotes)())->toBe([
        ['Não informado', 'Não informado', '', '40 U'],
        ['Toxina', 'Não informado', '', '40 U'],
        ['Não informado', 'X9', '', null],
    ])->and($d->resumo)->toBe([['Aplicações', '3'], ['Lotes diferentes', '1']]);
});

it('lotes: o mesmo lote no topo e na etiqueta é uma linha só', function () {
    ($this->mapa)(['produto' => 'Toxina', 'lote' => 't1', 'rastreio' => ['etiquetas' => [['produto' => 'toxina', 'lote' => 'T1', 'validade' => '05/2027']]]]);

    expect(($this->lotes)())->toBe([['toxina', 'T1', '05/2027', '40 U']]);
});

it('lotes: etiqueta desligada no mapa não vale', function () {
    ($this->mapa)(['produto' => 'Toxina', 'lote' => 'T1', 'rastreio' => ['mostrar' => false, 'etiquetas' => [['produto' => 'Toxina', 'lote' => 'VELHO', 'validade' => '']]]]);

    expect(array_column(($this->lotes)(), 1))->toBe(['T1']);
});

it('lotes: acha pelo número do lote, só no período, e o profissional vê só os seus', function () {
    ($this->mapa)(['produto' => 'Toxina', 'lote' => 'L2291', 'profissional_id' => $this->ana->id]);
    ($this->mapa)(['produto' => 'Toxina', 'lote' => 'H7704']);
    ($this->mapa)(['produto' => 'Toxina', 'lote' => 'L2291', 'aplicada_em' => '2026-11-30']);
    ($this->mapa)(['produto' => 'Toxina', 'lote' => 'L2291'])->delete();

    expect(relatorio('lotes', $this->user, busca: 'l2291')->linhas)->toHaveCount(1)
        ->and(relatorio('lotes', $this->ana)->linhas->pluck('lote')->all())->toBe(['L2291']);
});

it('não consultam o banco por linha', function (string $chave) {
    $contar = function () use ($chave) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        relatorio($chave, $this->user);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $criar = function () {
        pacoteVendido($this->user, 3);
        ($this->mapa)(['paciente_id' => Paciente::create(['nome' => 'Outra Fictícia'])->id, 'produto' => 'Toxina', 'lote' => 'T1']);
    };
    $criar();
    $contar();
    $antes = $contar();
    foreach (range(1, 4) as $_) {
        $criar();
    }

    expect($contar())->toBe($antes);
})->with(['recebimentos', 'pacotes', 'lotes']);

it('cada papel abre o que pode, e o financeiro desligado tira os de dinheiro', function () {
    // Ordem dos papéis: administrador, profissional, recepção.
    expect(($this->pode)('recebimentos'))->toBe([true, false, false])
        ->and(($this->pode)('pacotes'))->toBe([true, false, true])
        ->and(($this->pode)('lotes'))->toBe([true, true, false]);

    semFinanceiro($this->conta);
    $this->conta->refresh();
    expect(($this->pode)('recebimentos'))->toBe([false, false, false])
        ->and(($this->pode)('pacotes'))->toBe([false, false, false])
        ->and(($this->pode)('lotes'))->toBe([true, true, false]);
});
