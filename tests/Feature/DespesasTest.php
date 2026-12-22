<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Estoque\Models\Fornecedor;
use App\Domain\Financeiro\DespesaFluxo;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\CategoriaDespesa;
use App\Domain\Financeiro\Models\Despesa;
use App\Domain\Financeiro\SituacaoDespesa;
use App\Support\Fuso;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

require_once __DIR__.'/../DespesaSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
});

it('a clínica nova já tem as categorias de partida', function () {
    expect(CategoriaDespesa::count())->toBe(10)->and(CategoriaDespesa::where('sistema', 'compras')->sole()->nome)->toBe('Compras de produtos');
});

it('salvar duas vezes lança uma vez só', function () {
    $chave = (string) Str::uuid();
    lancar($this->user, ['chave' => $chave]);
    lancar($this->user, ['chave' => $chave]);

    expect(Despesa::count())->toBe(1);
});

it('recusa lançamento errado', function (array $dados, string $erro) {
    expect(fn () => lancar($this->user, $dados))->toThrow(VendaInvalida::class, $erro)->and(Despesa::count())->toBe(0);
})->with([
    'valor zero' => [['valor' => 0], 'maior que zero'],
    'meses demais' => [['vezes' => 61], 'no máximo 60'],
    'pago no futuro' => [['pago' => ['em' => Carbon::parse('2026-12-22'), 'valor' => 100, 'forma_id' => null]], 'não pode ser no futuro'],
    'sem descrição' => [['descricao' => '  '], 'descrição'],
]);

it('repetir pelo dia 31 cai no último dia dos meses curtos', function () {
    lancar($this->user, ['vencimento' => Carbon::parse('2027-01-31'), 'vezes' => 3, 'pago' => ['em' => Fuso::hoje(), 'valor' => 10000, 'forma_id' => null]]);
    $todas = Despesa::orderBy('parcela')->get();

    expect($todas->map(fn (Despesa $d) => $d->vencimento->toDateString())->all())->toBe(['2027-01-31', '2027-02-28', '2027-03-31'])
        ->and($todas->pluck('valor')->all())->toBe(['100.00', '100.00', '100.00'])
        ->and($todas->pluck('serie')->unique())->toHaveCount(1)
        ->and($todas->map(fn (Despesa $d) => $d->situacao())->all())->toBe([SituacaoDespesa::Paga, SituacaoDespesa::Aberta, SituacaoDespesa::Aberta]);
});

it('paga uma vez, com o valor que saiu, e o estorno volta a ficar em aberto', function () {
    $d = lancar($this->user, ['vencimento' => Carbon::parse('2026-12-10')]);
    expect($d->situacao())->toBe(SituacaoDespesa::Atrasada);

    DespesaFluxo::pagar($d, 10250, null, Fuso::hoje(), $this->user);
    expect($d->fresh())->valor_pago->toBe('102.50')->pago_em->toDateString()->toBe('2026-12-21')->paga_por->toBe($this->user->id);
    expect(fn () => DespesaFluxo::pagar($d, 100, null, Fuso::hoje(), $this->user))->toThrow(VendaInvalida::class, 'já foi paga');
    expect(fn () => DespesaFluxo::cancelar($d, $this->user, 'Engano'))->toThrow(VendaInvalida::class, 'Estorne o pagamento');

    DespesaFluxo::estornarPagamento($d, $this->user, 'Valor errado');
    expect($d->fresh())->pago_em->toBeNull()->valor_pago->toBeNull();
    DespesaFluxo::cancelar($d, $this->user, 'Engano');
    expect($d->fresh()->situacao())->toBe(SituacaoDespesa::Cancelada);
    expect(fn () => DespesaFluxo::pagar($d, 100, null, Fuso::hoje(), $this->user))->toThrow(VendaInvalida::class, 'cancelada');
});

it('cancelar esta e as próximas poupa as anteriores e as pagas', function () {
    lancar($this->user, ['vezes' => 4]);
    $p = Despesa::orderBy('parcela')->get();
    DespesaFluxo::pagar($p[2], 10000, null, Fuso::hoje(), $this->user);

    DespesaFluxo::cancelar($p[1], $this->user, 'Contrato encerrado', proximas: true);

    expect(Despesa::orderBy('parcela')->get()->map(fn (Despesa $d) => $d->situacao())->all())
        ->toBe([SituacaoDespesa::Aberta, SituacaoDespesa::Cancelada, SituacaoDespesa::Paga, SituacaoDespesa::Cancelada]);
});

it('não aceita fornecedor de outra clínica', function () {
    $outra = criarConta('Outra');
    $deFora = app(ContaAtual::class)->comoConta($outra, fn () => Fornecedor::create(['nome' => 'De fora']));

    expect(fn () => lancar($this->user, ['fornecedor_id' => $deFora->id]))->toThrow(ModelNotFoundException::class);
});
