<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\Parcela;
use App\Domain\Financeiro\Models\Recebimento;
use App\Domain\Financeiro\SituacaoParcela;
use App\Domain\Financeiro\VendaFluxo;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

require_once __DIR__.'/../FinanceiroSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-01-10 15:00', 'UTC'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->venda = vender($this->user, 10000, ['condicao' => 'depois', 'primeiro_vencimento' => Carbon::parse('2027-01-10')]);
    $this->parcela = $this->venda->parcelas[0];
    $this->receber = fn (int $v, $forma = null, $data = null, $chave = null) => VendaFluxo::receber($this->parcela, $v, $forma ?? forma(), $data ?? Fuso::hoje(), $this->user, $chave ?? (string) Str::uuid());
});

it('desconta a taxa e prevê quando o dinheiro cai', function () {
    $cartao = forma('Crédito à vista');
    $cartao->update(['taxa_percentual' => '3.49']);
    $r = ($this->receber)(10000, $cartao);

    expect($r->taxa)->toBe('3.49')->and($r->liquido)->toBe('96.51')->and($r->previsto_em->toDateString())->toBe('2027-02-09');
});

it('recebe uma parte e depois o resto', function () {
    ($this->receber)(4000);
    expect($this->parcela->fresh()->situacao())->toBe(SituacaoParcela::Parcial)->and($this->parcela->fresh()->saldo())->toBe(6000);

    ($this->receber)(6000);
    expect($this->parcela->fresh()->situacao())->toBe(SituacaoParcela::Paga)->and($this->venda->fresh()->quitada())->toBeTrue();
});

it('a mesma chave não recebe duas vezes', function () {
    $chave = (string) Str::uuid();
    ($this->receber)(4000, null, null, $chave);
    ($this->receber)(4000, null, null, $chave);

    expect(Recebimento::count())->toBe(1)->and($this->parcela->fresh()->saldo())->toBe(6000);
});

it('recusa o que não faz sentido', function () {
    expect(fn () => ($this->receber)(10001))->toThrow(VendaInvalida::class, 'O valor é maior que o saldo da parcela.')
        ->and(fn () => ($this->receber)(0))->toThrow(VendaInvalida::class, 'Informe um valor maior que zero.')
        ->and(fn () => ($this->receber)(100, null, Fuso::hoje()->addDay()))->toThrow(VendaInvalida::class, 'A data do recebimento não pode ser no futuro.');

    VendaFluxo::cancelar($this->venda, $this->user, 'x');
    expect(fn () => ($this->receber)(100))->toThrow(VendaInvalida::class, 'Esta venda foi cancelada.');
});

it('estorna sem apagar', function () {
    $r = ($this->receber)(10000);
    VendaFluxo::estornar($r, $this->user, 'Valor errado');

    expect($this->parcela->fresh()->situacao())->toBe(SituacaoParcela::Aberta)
        ->and($r->fresh()->estornado_por)->toBe($this->user->id)->and($r->fresh()->motivo_estorno)->toBe('Valor errado')
        ->and(fn () => VendaFluxo::estornar($r, $this->user, 'x'))->toThrow(VendaInvalida::class, 'Este recebimento já foi estornado.');
});

it('só atrasa quando o dia local vira', function () {
    $this->travelTo(Carbon::parse('2027-01-11 01:00', 'UTC'));
    expect($this->parcela->fresh()->situacao())->toBe(SituacaoParcela::Aberta)->and(Parcela::atrasadas()->count())->toBe(0);

    $this->travelTo(Carbon::parse('2027-01-11 12:00', 'UTC'));
    expect($this->parcela->fresh()->situacao())->toBe(SituacaoParcela::Atrasada)->and(Parcela::atrasadas()->count())->toBe(1);
});
