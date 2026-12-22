<?php

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\PacientePacote;
use App\Domain\Financeiro\Models\SessaoConsumida;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\PacoteFluxo;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Produtos\Models\Produto;
use App\Domain\Protocolos\Models\Acompanhamento;
use App\Domain\Protocolos\Models\Protocolo;
use App\Support\Fuso;
use Illuminate\Support\Carbon;

require_once __DIR__.'/../FinanceiroSupport.php';
require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->agendar = fn (PacientePacote $p, string $status = 'agendado', array $dados = []) => Atendimento::create($dados + [
        'paciente_id' => $p->paciente_id, 'procedimento_id' => $p->procedimento_id, 'data_hora' => Fuso::agora(), 'status' => $status,
    ]);
    $this->avulso = fn (Atendimento $a, array $itens = []) => vender($this->user, 0, ['paciente_id' => $a->paciente_id, 'atendimento_id' => $a->id,
        'itens' => $itens ?: [['tipo' => 'procedimento', 'id' => $a->procedimento_id, 'quantidade' => 1, 'preco' => 18000]]]);
    /** Outro saldo do mesmo paciente e procedimento. */
    $this->outroSaldo = function (PacientePacote $p, ?string $vence) {
        $novo = pacoteVendido($this->user, 10, ['paciente_id' => $p->paciente_id]);
        $novo->update(['procedimento_id' => $p->procedimento_id, 'vence_em' => $vence]);

        return $novo;
    };
});

it('usar 1 de 10 deixa 9', function () {
    $p = pacoteVendido($this->user);
    $a = ($this->agendar)($p);
    expect($p->restantes())->toBe(10);

    $a->update(['status' => 'realizado']);

    expect($p->restantes())->toBe(9)->and($a->sessao->usada_em->toDateString())->toBe('2026-12-21')
        ->and($a->sessao->registrada_por)->toBe($this->user->id)
        ->and($a->sessao->frase())->toBe("Sessão 1 de 10 do pacote {$p->nome}. Restam 9.");
});

it('a frase muda no fim do pacote', function () {
    $p = pacoteVendido($this->user, 2);
    expect(($this->agendar)($p, 'realizado')->sessao->frase())->toEndWith('Resta 1.')
        ->and(($this->agendar)($p, 'realizado')->sessao->frase())->toStartWith('Sessão 2 de 2')->toEndWith('Era a última sessão.');
});

it('dá baixa por qualquer caminho', function (string $caminho) {
    $p = pacoteVendido($this->user);

    if ($caminho === 'criar') {
        ($this->agendar)($p, 'realizado');
    } elseif ($caminho === 'protocolo') {
        $protocolo = Protocolo::create(['nome' => 'Teste']);
        $protocolo->etapas()->create(['titulo' => 'Sessão', 'procedimento_id' => $p->procedimento_id, 'dias_apos_inicio' => 0, 'ordem' => 1]);
        Acompanhamento::iniciar($p->paciente, $protocolo, Fuso::agora())->atendimentos()->first()->update(['status' => 'realizado']);
    } else {
        \Illuminate\Support\Facades\Storage::fake('docs');
        $ficha = assinar($this->conta, fichaPronta($this->conta));
        $ficha->forceFill(['atendimento_id' => ($this->agendar)($p)->id])->save();
        FichaFluxo::registrarAplicacao($ficha, ['aplicada_em' => Fuso::hoje(), 'pontos' => []], $this->user);
        FichaFluxo::finalizar($ficha, $this->user, assinaturaPng(), 'CRBM', '1234');
    }

    expect($p->restantes())->toBe(9);
})->with(['criar', 'protocolo', 'ficha']);

it('falta e cancelamento não gastam', function (string $status) {
    $p = pacoteVendido($this->user);
    ($this->agendar)($p)->update(['status' => $status]);

    expect($p->restantes())->toBe(10);
})->with(['faltou', 'cancelado']);

it('ida e volta deixa uma baixa ativa e uma desfeita', function () {
    $p = pacoteVendido($this->user);
    $a = ($this->agendar)($p, 'realizado');
    $a->update(['status' => 'agendado']);
    expect($p->restantes())->toBe(10);
    $a->update(['status' => 'realizado']);

    expect($p->restantes())->toBe(9)->and($p->usos()->count())->toBe(2)->and($p->usos()->whereNotNull('estornada_em')->sole()->motivo_estorno)->toBe('Atendimento alterado');
});

it('salvar de novo não gasta, nem refaz a baixa desfeita à mão', function () {
    $p = pacoteVendido($this->user);
    $a = ($this->agendar)($p, 'realizado');
    $a->update(['observacoes' => 'um']);
    expect($p->restantes())->toBe(9);

    PacoteFluxo::desfazer($a->sessao, $this->user, 'Cobrar à parte');
    $a->update(['observacoes' => 'dois']);
    Atendimento::find($a->id)->update(['observacoes' => 'três']);
    expect($p->restantes())->toBe(10);
});

it('trocar paciente ou procedimento devolve e usa do certo', function (string $campo) {
    [$p, $outro] = [pacoteVendido($this->user), pacoteVendido($this->user)];
    $campo === 'paciente_id' ? $outro->update(['procedimento_id' => $p->procedimento_id]) : $outro->update(['paciente_id' => $p->paciente_id]);
    ($this->agendar)($p, 'realizado')->update([$campo => $outro->$campo]);

    expect($p->restantes())->toBe(10)->and($outro->restantes())->toBe(9);
})->with(['paciente_id', 'procedimento_id']);

it('excluir o atendimento devolve e guarda o histórico', function () {
    $p = pacoteVendido($this->user);
    ($this->agendar)($p, 'realizado')->delete();

    expect($p->restantes())->toBe(10)->and($p->usos()->sole()->motivo_estorno)->toBe('Atendimento excluído');
});

it('atendimento já pago avulso não gasta sessão', function () {
    $p = pacoteVendido($this->user);
    $a = ($this->agendar)($p);
    ($this->avulso)($a);
    $a->update(['status' => 'realizado']);

    expect($p->restantes())->toBe(10);
});

it('cancelar a cobrança avulsa passa a usar o pacote', function () {
    $p = pacoteVendido($this->user);
    $a = ($this->agendar)($p);
    $v = vender($this->user, 0, ['paciente_id' => $a->paciente_id, 'atendimento_id' => $a->id, 'condicao' => 'depois', 'forma_pagamento_id' => null,
        'itens' => [['tipo' => 'procedimento', 'id' => $a->procedimento_id, 'quantidade' => 1, 'preco' => 100]]]);
    $a->update(['status' => 'realizado']);
    VendaFluxo::cancelar($v, $this->user, 'Tinha pacote');

    expect($p->restantes())->toBe(9);
});

it('comprar na hora já desconta a sessão do atendimento', function () {
    $pacote = cadastrarPacote();
    $a = Atendimento::create(['paciente_id' => Paciente::create(['nome' => 'Ana'])->id, 'procedimento_id' => $pacote->itens[0]->procedimento_id, 'data_hora' => Fuso::agora()->subDay(), 'status' => 'realizado']);
    ($this->avulso)($a, [['tipo' => 'pacote', 'id' => $pacote->id, 'quantidade' => 1, 'preco' => 150000]]);

    expect(PacientePacote::sole()->restantes())->toBe(9);
});

it('pacote comprado depois não paga atendimento antigo', function () {
    $p = pacoteVendido($this->user);
    ($this->agendar)($p, 'realizado', ['data_hora' => Fuso::agora()->subDays(3)]);

    expect($p->restantes())->toBe(10);
});

it('não cobra avulso o que já saiu do pacote, mas deixa vender um produto', function () {
    $a = ($this->agendar)(pacoteVendido($this->user), 'realizado');
    expect(fn () => ($this->avulso)($a))->toThrow(VendaInvalida::class, 'Este atendimento já usou uma sessão do pacote. Desfaça a baixa para cobrar à parte.');

    ($this->avulso)($a, [['tipo' => 'produto', 'id' => Produto::create(['descricao' => 'Creme', 'unidade' => 'un'])->id, 'quantidade' => 1, 'preco' => 5000]]);
    expect(Venda::where('atendimento_id', $a->id)->count())->toBe(1);
});

it('usa primeiro o que vence antes, e só o que vale', function () {
    $semValidade = pacoteVendido($this->user);
    $em60 = ($this->outroSaldo)($semValidade, '2027-02-19');
    $em30 = ($this->outroSaldo)($semValidade, '2027-01-20');
    $vencido = ($this->outroSaldo)($semValidade, '2026-12-20');
    $encerrado = ($this->outroSaldo)($semValidade, '2026-12-25');
    PacoteFluxo::encerrar($encerrado, $this->user, 'x');
    $cancelado = ($this->outroSaldo)($semValidade, '2026-12-25');
    $cancelado->venda->update(['cancelada_em' => now()]);
    ($this->agendar)($semValidade, 'realizado');

    expect(array_map(fn ($p) => $p->usosAtivos()->count(), [$semValidade, $em60, $em30, $vencido, $encerrado, $cancelado]))->toBe([0, 0, 1, 0, 0, 0]);
});

it('a última sessão vale para um atendimento só', function () {
    $p = pacoteVendido($this->user, 1);
    [$a, $b] = [($this->agendar)($p, 'realizado'), ($this->agendar)($p, 'realizado')];

    expect($p->restantes())->toBe(0)->and($a->sessao)->not->toBeNull()->and($b->sessao)->toBeNull();
});

it('não usa saldo de outra clínica', function () {
    $b = criarConta('Outra');
    $saldoB = comoConta($b, fn () => pacoteVendido(criarUsuario($b)));
    $p = Paciente::create(['nome' => 'Ana']);
    Atendimento::create(['paciente_id' => $p->id, 'procedimento_id' => Procedimento::create(['nome' => 'X'])->id, 'data_hora' => Fuso::agora(), 'status' => 'realizado']);

    expect(comoConta($b, fn () => $saldoB->restantes()))->toBe(10)->and(SessaoConsumida::count())->toBe(0);
});

it('se a baixa falhar, o atendimento não fica realizado', function () {
    $a = ($this->agendar)(pacoteVendido($this->user));
    SessaoConsumida::creating(fn () => throw new RuntimeException('falhou'));

    expect(fn () => $a->update(['status' => 'realizado']))->toThrow(RuntimeException::class)
        ->and($a->fresh()->status->value)->toBe('agendado');
});

it('se a exclusão do atendimento falhar, a sessão continua usada', function () {
    $p = pacoteVendido($this->user);
    $a = ($this->agendar)($p, 'realizado');
    Atendimento::deleted(fn () => throw new RuntimeException('falhou'));

    expect(fn () => $a->delete())->toThrow(RuntimeException::class)
        ->and(Atendimento::find($a->id))->not->toBeNull()->and($p->restantes())->toBe(9);
});

it('voltar atrás e refazer devolve a sessão ao mesmo pacote, mesmo encerrado depois', function () {
    $p = pacoteVendido($this->user);
    $a = ($this->agendar)($p, 'realizado');
    $this->travel(1)->minutes();
    PacoteFluxo::encerrar($p, $this->user, 'Desistiu');
    $this->travel(1)->minutes();

    $a->update(['status' => 'agendado']);
    $a->update(['status' => 'realizado']);

    expect($a->sessao?->paciente_pacote_id)->toBe($p->id);
});

it('sessão devolvida antes de encerrar não volta a ser usada', function () {
    $p = pacoteVendido($this->user);
    $a = ($this->agendar)($p, 'realizado');
    $a->update(['status' => 'agendado']);
    $this->travel(1)->minutes();
    PacoteFluxo::encerrar($p, $this->user, 'Desistiu');

    $a->update(['status' => 'realizado']);

    expect($a->sessao)->toBeNull();
});

it('mudar só a data do atendimento realizado muda o dia do uso, sem refazer uma baixa desfeita', function () {
    $p = pacoteVendido($this->user, dados: ['data' => Carbon::parse('2026-12-01')]);
    $a = ($this->agendar)($p, 'realizado');
    $a->update(['data_hora' => '2026-12-18 10:00']);
    expect($p->usosAtivos()->sole()->usada_em->toDateString())->toBe('2026-12-18');

    PacoteFluxo::desfazer($a->sessao()->sole(), $this->user, 'Cortesia');
    $a->update(['data_hora' => '2026-12-17 10:00']);
    expect($p->restantes())->toBe(10);
});
