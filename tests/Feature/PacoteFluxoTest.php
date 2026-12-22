<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\PacientePacote;
use App\Domain\Financeiro\Models\Pacote;
use App\Domain\Financeiro\PacoteFluxo;
use App\Domain\Financeiro\SituacaoPacote;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

require_once __DIR__.'/../FinanceiroSupport.php';

beforeEach(function () {
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
});

it('vender cria o saldo, por procedimento e multiplicado pela quantidade', function () {
    $p = pacoteVendido($this->user);
    expect($p->restantes())->toBe(10)->and($p->situacao())->toBe(SituacaoPacote::Ativo)->and($p->preco_avulso)->toBe('180.00');

    $combo = cadastrarPacote(5);
    $combo->itens()->create(['procedimento_id' => Procedimento::create(['nome' => 'Peeling'])->id, 'sessoes' => 2]);
    $v = vender($this->user, 0, ['itens' => [['tipo' => 'pacote', 'id' => $combo->id, 'quantidade' => 2, 'preco' => 100]]]);

    expect(PacientePacote::where('venda_id', $v->id)->orderBy('id')->pluck('sessoes')->all())->toBe([10, 4]);
});

it('calcula a validade a partir da venda', function () {
    $this->travelTo(Carbon::parse('2026-08-31 15:00'));

    expect(pacoteVendido($this->user, pacote: ['validade_meses' => 6])->vence_em->toDateString())->toBe('2027-02-28')
        ->and(pacoteVendido($this->user)->vence_em)->toBeNull();
});

it('a mesma chave não duplica o saldo', function () {
    $dados = ['chave' => (string) Str::uuid(), 'itens' => [['tipo' => 'pacote', 'id' => cadastrarPacote()->id, 'quantidade' => 1, 'preco' => 100]]];
    vender($this->user, 0, $dados);
    vender($this->user, 0, $dados);

    expect(PacientePacote::count())->toBe(1);
});

it('o saldo não muda quando o cadastro muda', function () {
    $p = pacoteVendido($this->user);
    $antes = $p->fresh()->only(['nome', 'procedimento_nome', 'sessoes', 'preco_avulso']);
    Pacote::sole()->update(['nome' => 'Outro', 'preco' => '1.00', 'ativo' => false]);
    Pacote::sole()->itens()->update(['sessoes' => 3]);
    $p->procedimento->update(['nome' => 'Renomeado', 'preco' => '1.00']);

    expect($p->fresh()->only(['nome', 'procedimento_nome', 'sessoes', 'preco_avulso']))->toBe($antes);
});

it('guarda o custo do pacote no item da venda', function () {
    expect(pacoteVendido($this->user)->venda->itens[0]->custo_unitario)->toBe('400.00');
});

it('só cancela a venda de pacote sem uso', function () {
    $dados = ['condicao' => 'depois', 'forma_pagamento_id' => null];
    $livre = pacoteVendido($this->user, dados: $dados);
    VendaFluxo::cancelar($livre->venda, $this->user, 'Engano');
    expect($livre->fresh()->situacao())->toBe(SituacaoPacote::Cancelado);

    $usado = pacoteVendido($this->user, dados: $dados);
    PacoteFluxo::darBaixa($usado, Fuso::hoje(), $this->user);
    expect(fn () => VendaFluxo::cancelar($usado->venda, $this->user, 'Engano'))
        ->toThrow(VendaInvalida::class, 'Este pacote já teve sessões usadas. Desfaça as baixas antes de cancelar.');
});

it('no dia do vencimento ainda vale, pelo relógio da clínica', function () {
    $this->travelTo(Carbon::parse('2027-01-10 15:00'));
    $p = pacoteVendido($this->user, pacote: ['validade_meses' => 1]);

    $this->travelTo(Carbon::parse('2027-02-11 02:00')); // 23h do dia 10 em Fortaleza
    expect($p->fresh()->situacao())->toBe(SituacaoPacote::Ativo);
    $this->travelTo(Carbon::parse('2027-02-11 12:00'));
    expect($p->fresh()->situacao())->toBe(SituacaoPacote::Vencido);
});

it('recusa baixa manual sem saldo, vencida, no futuro ou de pacote parado', function () {
    $p = pacoteVendido($this->user, 2, pacote: ['validade_meses' => 1]);
    expect(fn () => PacoteFluxo::darBaixa($p, Fuso::hoje()->addDay(), $this->user))->toThrow(VendaInvalida::class, 'A data do uso não pode ser no futuro.')
        ->and(fn () => PacoteFluxo::darBaixa($p, Fuso::hoje(), $this->user, 3))->toThrow(VendaInvalida::class, 'Só restam 2 sessões neste pacote.')
        ->and($p->usos()->count())->toBe(0);

    PacoteFluxo::encerrar($p, $this->user, 'Desistiu');
    expect($p->fresh()->situacao())->toBe(SituacaoPacote::Encerrado)
        ->and(fn () => PacoteFluxo::darBaixa($p, Fuso::hoje(), $this->user))->toThrow(VendaInvalida::class, 'Este pacote não está ativo.')
        ->and(fn () => PacoteFluxo::encerrar($p, $this->user, 'De novo'))->toThrow(VendaInvalida::class, 'Este pacote não está ativo.');

    $v = pacoteVendido($this->user, pacote: ['validade_meses' => 1]);
    $this->travel(3)->months();
    expect(fn () => PacoteFluxo::darBaixa($v, Fuso::hoje(), $this->user))->toThrow(VendaInvalida::class, 'Este pacote venceu. Prorrogue antes de dar baixa.');
    PacoteFluxo::prorrogar($v, Fuso::hoje()->addMonth());
    expect($v->fresh()->situacao())->toBe(SituacaoPacote::Ativo);
});

it('desfaz uma baixa uma vez só', function () {
    $p = pacoteVendido($this->user);
    $uso = PacoteFluxo::darBaixa($p, Fuso::hoje(), $this->user)->first();
    PacoteFluxo::desfazer($uso, $this->user, 'Engano');

    expect($p->fresh()->restantes())->toBe(10)->and($uso->fresh()->motivo_estorno)->toBe('Engano')
        ->and(fn () => PacoteFluxo::desfazer($uso, $this->user, 'De novo'))->toThrow(VendaInvalida::class, 'Esta baixa já foi desfeita.');
});
