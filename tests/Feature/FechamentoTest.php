<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\ComissaoFluxo;
use App\Domain\Financeiro\DespesaFluxo;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\Despesa;
use App\Domain\Financeiro\Models\FechamentoComissao;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\VendaFluxo;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

require_once __DIR__.'/../ComissaoSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->ana = profissional($this->conta);
    regra();
});

it('fecha uma vez, gera a conta e não repete', function () {
    venderCom($this->user, $this->ana);
    $chave = (string) Str::uuid();
    $f = fechar($this->user, $this->ana, ['chave' => $chave, 'vencimento' => Carbon::parse('2027-01-05')]);
    fechar($this->user, $this->ana, ['chave' => $chave]);

    expect(FechamentoComissao::count())->toBe(1)->and($f->total)->toBe('10.00')->and(Despesa::sole())->valor->toBe('10.00')
        ->fechamento_id->toBe($f->id)->descricao->toContain($this->ana->name)->and(Despesa::sole()->categoria->sistema)->toBe('comissoes')
        ->and(Despesa::sole()->vencimento->toDateString())->toBe('2027-01-05');
    expect(fn () => fechar($this->user, $this->ana))->toThrow(VendaInvalida::class, 'Nada a fechar');
    expect(fn () => fechar($this->user, $this->ana, ['ate' => Carbon::parse('2026-12-22')]))->toThrow(VendaInvalida::class, 'futuro');
});

it('estorno depois de fechado vira desconto no próximo, uma vez só', function () {
    $venda = venderCom($this->user, $this->ana);
    fechar($this->user, $this->ana);
    VendaFluxo::estornar($venda->recebimentos->sole(), $this->user, 'Engano');
    expect(devidoA($this->ana))->toBe(-1000);
    expect(fn () => fechar($this->user, $this->ana))->toThrow(VendaInvalida::class, 'negativo');

    venderCom($this->user, $this->ana, 30000);
    expect(fechar($this->user, $this->ana)->total)->toBe('20.00')->and(devidoA($this->ana))->toBe(0);
});

it('cancelar o fechamento libera as linhas e a conta; paga exige estorno', function () {
    venderCom($this->user, $this->ana);
    $f = fechar($this->user, $this->ana);
    $d = Despesa::sole();
    expect(fn () => DespesaFluxo::cancelar($d, $this->user, 'x'))->toThrow(VendaInvalida::class, 'cancele o fechamento');

    DespesaFluxo::pagar($d, 1000, null, Fuso::hoje(), $this->user);
    expect(fn () => ComissaoFluxo::cancelar($f, $this->user, 'Engano'))->toThrow(VendaInvalida::class, 'Estorne');
    DespesaFluxo::estornarPagamento($d, $this->user, 'Engano');
    ComissaoFluxo::cancelar($f, $this->user, 'Engano');

    expect($d->fresh()->cancelada_em)->not->toBeNull()->and($f->fresh()->cancelado_em)->not->toBeNull()->and(devidoA($this->ana))->toBe(1000)
        ->and(Venda::temRegistroDe($this->ana))->toBeTrue();
});
