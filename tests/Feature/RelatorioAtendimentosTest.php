<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Exames\Models\Exame;
use App\Domain\Financeiro\Models\SessaoConsumida;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Produtos\Models\Produto;
use App\Domain\Relatorios\Relatorio;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../RelatorioSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->ana = profissional($this->conta);
    $this->unica = fn (...$filtros) => relatorio('atendimentos', $this->user, ...$filtros)->linhas->sole();
});

it('só entra o realizado', function () {
    $certo = atendido($this->ana);
    foreach (['agendado', 'faltou', 'cancelado'] as $status) {
        atendido($this->ana, dados: ['status' => $status]);
    }

    expect(($this->unica)()['atendimento_id'])->toBe($certo->id);
});

it('mostra o valor com desconto e como está a cobrança', function () {
    $venda = cobrar($this->user, atendido($this->ana), 10000, ['desconto' => 2000, 'condicao' => 'depois', 'primeiro_vencimento' => Fuso::hoje()]);
    expect(($this->unica)())->toMatchArray(['valor' => 8000, 'cobranca' => 'Em aberto']);

    $parcela = $venda->parcelas->sole();
    VendaFluxo::receber($parcela, 5000, forma(), Fuso::hoje(), $this->user, (string) Str::uuid());
    expect(($this->unica)()['cobranca'])->toBe('Em aberto');

    VendaFluxo::dispensar($parcela->refresh(), $this->user, 'Combinado');
    expect(($this->unica)())->toMatchArray(['valor' => 8000, 'cobranca' => 'Dispensado']);
});

it('mostra pago', function () {
    cobrar($this->user, atendido($this->ana));

    expect(($this->unica)())->toMatchArray(['valor' => 10000, 'cobranca' => 'Pago']);
});

it('dois procedimentos são duas linhas e um atendimento', function () {
    $a = atendido($this->ana);
    $outro = Procedimento::create(['nome' => 'Extra', 'preco' => '50.00']);
    cobrar($this->user, $a, dados: ['itens' => [
        ['tipo' => 'procedimento', 'id' => $a->procedimento_id, 'quantidade' => 1, 'preco' => 10001],
        ['tipo' => 'procedimento', 'id' => $outro->id, 'quantidade' => 3, 'preco' => 3333],
    ], 'desconto' => 777]);
    $d = relatorio('atendimentos', $this->user);

    expect($d->linhas)->toHaveCount(2)->and($d->resumo[0])->toBe(['Atendimentos', '1'])
        ->and($d->linhas->pluck('quantidade')->all())->toBe([1, 3])
        ->and($d->linhas[1]['procedimento'])->toBe('Extra (3x)')
        ->and($d->totais()['valor'])->toBe($d->linhas->sum('valor'))->toBe(10001 + 9999 - 777);
});

it('produto e exame não viram linha', function () {
    $a = atendido($this->ana);
    cobrar($this->user, $a, dados: ['itens' => [
        ['tipo' => 'procedimento', 'id' => $a->procedimento_id, 'quantidade' => 1, 'preco' => 10000],
        ['tipo' => 'exame', 'id' => Exame::create(['nome' => 'Hemograma'])->id, 'quantidade' => 1, 'preco' => 4000],
        ['tipo' => 'produto', 'id' => Produto::create(['descricao' => 'Creme', 'unidade' => 'un'])->id, 'quantidade' => 1, 'preco' => 5000],
    ]]);

    expect(($this->unica)()['valor'])->toBe(10000);
});

it('sessão de pacote vale a parte dela, e a venda do pacote não soma', function () {
    $saldo = pacoteVendido($this->user);
    atendido($this->ana, '2026-12-21 09:00', ['paciente_id' => $saldo->paciente_id, 'procedimento_id' => $saldo->procedimento_id]);

    expect(($this->unica)())->toMatchArray(['valor' => 15000, 'cobranca' => 'Pacote']);
});

it('pacote vendido no próprio atendimento também não soma', function () {
    $pacote = cadastrarPacote();
    $a = atendido($this->ana, dados: ['procedimento_id' => $pacote->itens->sole()->procedimento_id]);
    cobrar($this->user, $a, dados: ['itens' => [['tipo' => 'pacote', 'id' => $pacote->id, 'quantidade' => 1, 'preco' => 150000]]]);

    expect(SessaoConsumida::count())->toBe(1)->and(($this->unica)())->toMatchArray(['valor' => 15000, 'cobranca' => 'Pacote']);
});

it('venda sem o procedimento do atendimento', function () {
    $a = atendido($this->ana);
    cobrar($this->user, $a, dados: ['itens' => [['tipo' => 'exame', 'id' => Exame::create(['nome' => 'Hemograma'])->id, 'quantidade' => 1, 'preco' => 4000]]]);

    expect(($this->unica)())->toMatchArray(['valor' => 0, 'cobranca' => 'Fora da venda']);
});

it('cortesia, sem venda e venda cancelada valem zero', function () {
    cobrar($this->user, atendido($this->ana, '2026-12-03 09:00'), 10000, ['desconto' => 10000]);
    atendido($this->ana, '2026-12-02 09:00');
    VendaFluxo::cancelar(cobrar($this->user, atendido($this->ana, '2026-12-01 09:00'), dados: ['condicao' => 'depois', 'primeiro_vencimento' => Fuso::hoje()]), $this->user, 'Engano');
    $d = relatorio('atendimentos', $this->user);

    expect($d->linhas->pluck('cobranca')->all())->toBe(['Cortesia', 'Não cobrado', 'Não cobrado'])->and($d->totais()['valor'])->toBe(0);
});

it('vale o profissional do item, depois o do atendimento', function () {
    $duda = profissional($this->conta);
    $duda->update(['name' => 'Duda Fictícia']);
    $a = atendido($this->ana, '2026-12-03 09:00');
    cobrar($this->user, $a, dados: ['itens' => [['tipo' => 'procedimento', 'id' => $a->procedimento_id, 'quantidade' => 1, 'preco' => 100, 'profissional_id' => $duda->id]]]);
    cobrar($this->user, atendido($this->ana, '2026-12-02 09:00'));
    atendido(null, '2026-12-01 09:00');

    expect(relatorio('atendimentos', $this->user)->linhas->pluck('profissional')->all())->toBe(['Duda Fictícia', $this->ana->name, 'Sem profissional'])
        ->and(relatorio('atendimentos', $this->user, profissional: $duda->id)->linhas)->toHaveCount(1);
});

it('paciente excluído e atendimento sem procedimento continuam na lista', function () {
    $a = atendido($this->ana, dados: ['procedimento_id' => null]);
    $a->paciente->delete();

    expect(($this->unica)())->toMatchArray(['paciente' => 'Bia Fictícia', 'procedimento' => 'Sem procedimento']);
});

it('respeita o fim do mês no horário do relógio', function () {
    atendido($this->ana, '2026-12-31 23:30');
    atendido($this->ana, '2027-01-01 00:00');

    expect(($this->unica)()['data']->format('Y-m-d H:i'))->toBe('2026-12-31 23:30');
});

it('o profissional vê só os próprios e sem valores', function () {
    $duda = profissional($this->conta);
    $meu = atendido($this->ana);
    cobrar($this->user, $meu);
    atendido($duda);
    $d = relatorio('atendimentos', $this->ana, profissional: $duda->id);

    expect($d->linhas->sole()['atendimento_id'])->toBe($meu->id)
        ->and($d->linhas->sole())->not->toHaveKeys(['valor'])->not->toHaveKeys(['cobranca'])
        ->and(colunasDe($d))->toBe(['paciente', 'data', 'procedimento', 'profissional'])
        ->and(collect($d->resumo)->pluck(0)->all())->toBe(['Atendimentos', 'Pacientes diferentes']);
});

it('sem financeiro no plano, some o valor', function () {
    semFinanceiro($this->conta);
    atendido($this->ana);

    expect(colunasDe(relatorio('atendimentos', $this->user->fresh())))->not->toContain('valor')->not->toContain('cobranca');
});

it('busca sem ligar para acento nem maiúscula e refaz o resumo', function () {
    atendido($this->ana, dados: ['paciente_id' => Paciente::create(['nome' => 'José Fictício'])->id]);
    atendido($this->ana);
    $d = relatorio('atendimentos', $this->user, busca: 'JOSE');

    expect($d->linhas->sole()['paciente'])->toBe('José Fictício')->and($d->resumo[0])->toBe(['Atendimentos', '1']);
});

it('troca os nomes por iniciais', function () {
    atendido($this->ana, dados: ['paciente_id' => Paciente::create(['nome' => 'Ana Beatriz  Lima'])->id]);

    expect(relatorio('atendimentos', $this->user)->comIniciais()->linhas->sole()['paciente'])->toBe('A. B. L.');
});

it('não vê outra clínica', function () {
    $outra = criarConta('Outra');
    comoConta($outra, fn () => atendido(profissional($outra)));

    expect(relatorio('atendimentos', $this->user)->linhas)->toBeEmpty();
});

it('não consulta o banco por linha', function () {
    $criar = function () {
        cobrar($this->user, atendido($this->ana));
        $saldo = pacoteVendido($this->user);
        atendido($this->ana, '2026-12-21 09:00', ['paciente_id' => $saldo->paciente_id, 'procedimento_id' => $saldo->procedimento_id]);
    };
    $contar = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        relatorio('atendimentos', $this->user);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $criar();
    $contar();
    $antes = $contar();
    foreach (range(1, 9) as $_) {
        $criar();
    }

    expect($contar())->toBe($antes)->and(SessaoConsumida::count())->toBe(10);
});

it('quem abre', function () {
    foreach (PapelUsuario::cases() as $papel) {
        expect(Relatorio::Atendimentos->definicao()->pode(criarUsuario($this->conta, $papel)))->toBeTrue();
    }
});
