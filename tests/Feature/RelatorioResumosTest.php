<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Exames\Models\Exame;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Relatorios\Relatorio;
use Illuminate\Support\Carbon;

require_once __DIR__.'/../RelatorioSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->ana = profissional($this->conta);
    $this->ana->update(['name' => 'Ana Fictícia']);
    $this->duda = profissional($this->conta);
    $this->duda->update(['name' => 'Duda Fictícia']);
    $this->botox = Procedimento::create(['nome' => 'Botox', 'preco' => '120.00']);
    $this->peeling = Procedimento::create(['nome' => 'Peeling', 'preco' => null]);

    /** Botox 2 x 100,00 (Ana) e Peeling 1 x 50,00 (Duda). */
    $this->movimento = function () {
        $primeiro = atendido($this->ana, dados: ['procedimento_id' => $this->botox->id]);
        cobrar($this->user, $primeiro);
        cobrar($this->user, atendido($this->ana, dados: ['procedimento_id' => $this->botox->id, 'paciente_id' => $primeiro->paciente_id]));
        cobrar($this->user, atendido($this->duda, dados: ['procedimento_id' => $this->peeling->id]), 5000);
    };
});

it('agrupa por procedimento, do maior valor para o menor', function () {
    ($this->movimento)();
    $d = relatorio('procedimentos', $this->user);

    expect($d->linhas->map(fn ($l) => [$l['procedimento'], $l['quantidade'], $l['medio'], $l['valor'], $l['barra']])->all())
        ->toBe([['Botox', 2, 10000, 20000, 100], ['Peeling', 1, 5000, 5000, 25]])
        ->and($d->totais())->toBe(['quantidade' => 3, 'valor' => 25000])
        ->and($d->resumo)->toBe([['Procedimentos feitos', '3'], ['Mais feito', 'Botox']]);
});

it('soma a quantidade do item e aguenta tudo zerado', function () {
    $a = atendido($this->ana, dados: ['procedimento_id' => $this->botox->id]);
    cobrar($this->user, $a, dados: ['desconto' => 300, 'itens' => [['tipo' => 'procedimento', 'id' => $this->botox->id, 'quantidade' => 3, 'preco' => 100]]]);

    expect(relatorio('procedimentos', $this->user)->linhas->sole())->toMatchArray(['quantidade' => 3, 'medio' => 0, 'valor' => 0, 'barra' => 0]);
});

it('sem nada no período, não inventa o mais feito', function () {
    expect(relatorio('procedimentos', $this->user)->resumo)->toBe([['Procedimentos feitos', '0']]);
});

it('o profissional vê os próprios procedimentos por quantidade, sem valor', function () {
    ($this->movimento)();
    $d = relatorio('procedimentos', $this->ana, profissional: $this->duda->id);

    expect(colunasDe($d))->toBe(['procedimento', 'barra', 'quantidade'])
        ->and($d->linhas->sole())->toMatchArray(['procedimento' => 'Botox', 'quantidade' => 2, 'barra' => 100])->not->toHaveKeys(['valor'])->not->toHaveKeys(['medio']);
});

it('produção por profissional bate com os atendimentos', function () {
    ($this->movimento)();
    $d = relatorio('producao', $this->user);

    expect($d->linhas->map(fn ($l) => [$l['profissional'], $l['atendimentos'], $l['pacientes'], $l['valor'], $l['barra']])->all())
        ->toBe([['Ana Fictícia', 2, 1, 20000, 100], ['Duda Fictícia', 1, 1, 5000, 25]])
        ->and($d->totais()['valor'])->toBe(relatorio('atendimentos', $this->user)->totais()['valor']);
});

it('atendimento feito por duas pessoas conta uma vez no resumo', function () {
    $a = atendido($this->ana, dados: ['procedimento_id' => $this->botox->id]);
    cobrar($this->user, $a, dados: ['itens' => [
        ['tipo' => 'procedimento', 'id' => $this->botox->id, 'quantidade' => 1, 'preco' => 100, 'profissional_id' => $this->ana->id],
        ['tipo' => 'procedimento', 'id' => $this->peeling->id, 'quantidade' => 1, 'preco' => 100, 'profissional_id' => $this->duda->id],
    ]]);
    $d = relatorio('producao', $this->user);

    expect($d->linhas)->toHaveCount(2)->and($d->resumo[0])->toBe(['Atendimentos', '1']);
});

it('não cobrados: só o realizado sem venda nem pacote, com o preço de tabela', function () {
    ($this->movimento)();
    cobrar($this->user, atendido($this->ana), 10000, ['desconto' => 10000]);
    cobrar($this->user, atendido($this->ana), dados: ['itens' => [['tipo' => 'exame', 'id' => Exame::create(['nome' => 'Hemograma'])->id, 'quantidade' => 1, 'preco' => 4000]]]);
    $saldo = pacoteVendido($this->user);
    atendido($this->ana, '2026-12-21 09:00', ['paciente_id' => $saldo->paciente_id, 'procedimento_id' => $saldo->procedimento_id]);
    atendido($this->ana, '2026-12-11 09:00', ['procedimento_id' => $this->botox->id]);
    atendido($this->ana, '2026-12-10 09:00', ['procedimento_id' => $this->peeling->id]);
    $d = relatorio('nao-cobrados', $this->user);

    expect($d->linhas->map(fn ($l) => [$l['procedimento'], $l['tabela']])->all())->toBe([['Botox', 12000], ['Peeling', null]])
        ->and($d->resumo)->toBe([['Atendimentos sem cobrança', '2'], ['Pela tabela', 'R$ 120,00']]);
});

it('cada papel abre o que pode', function (string $chave, array $esperado) {
    $pode = fn (PapelUsuario $p) => Relatorio::from($chave)->definicao()->pode(criarUsuario($this->conta, $p)->fresh());

    expect([$pode(PapelUsuario::Admin), $pode(PapelUsuario::Recepcao), $pode(PapelUsuario::Profissional)])->toBe($esperado);
    semFinanceiro($this->conta);
    $semModulo = $chave === 'procedimentos';
    expect($pode(PapelUsuario::Admin))->toBe($semModulo);
})->with([['procedimentos', [true, false, true]], ['producao', [true, false, false]], ['nao-cobrados', [true, true, false]]]);
