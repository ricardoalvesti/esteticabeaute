<?php

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\Parcela;
use App\Domain\Financeiro\Models\Recebimento;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\SituacaoParcela;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Produtos\Models\Produto;
use App\Support\Fuso;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;

require_once __DIR__.'/../FinanceiroSupport.php';

beforeEach(function () {
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
});

it('recebe tudo agora', function () {
    $v = vender($this->user);

    expect($v->numero)->toBe(1)->and($v->total)->toBe('180.00')->and($v->quitada())->toBeTrue()
        ->and($v->parcelas)->toHaveCount(1)->and($v->parcelas[0]->situacao())->toBe(SituacaoParcela::Paga)
        ->and($v->recebimentos)->toHaveCount(1)->and($v->criada_por)->toBe($this->user->id);
});

it('recebe um sinal e divide o resto', function () {
    $v = vender($this->user, 30000, ['condicao' => 'sinal', 'sinal' => 10000, 'vezes' => 2]);

    expect($v->parcelas->pluck('valor')->all())->toBe(['100.00', '100.00', '100.00'])
        ->and($v->saldo())->toBe(20000)->and($v->quitada())->toBeFalse()
        ->and($v->parcelas[0]->vencimento->toDateString())->toBe(Fuso::hoje()->toDateString())
        ->and($v->parcelas[1]->vencimento->toDateString())->toBe(Fuso::hoje()->addMonthNoOverflow()->toDateString());
});

it('deixa para depois em três vezes, sem perder centavo', function () {
    $v = vender($this->user, 10000, ['condicao' => 'depois', 'vezes' => 3, 'forma_pagamento_id' => null]);

    expect($v->parcelas->pluck('valor')->all())->toBe(['33.34', '33.33', '33.33'])->and(Recebimento::count())->toBe(0);
});

it('a mesma chave não duplica a venda', function () {
    $chave = (string) Str::uuid();
    $a = vender($this->user, 18000, ['chave' => $chave]);
    $b = vender($this->user, 18000, ['chave' => $chave]);

    expect($b->id)->toBe($a->id)->and(Venda::count())->toBe(1)->and(Recebimento::count())->toBe(1);
});

it('um atendimento tem uma cobrança só, até cancelar', function () {
    $p = Paciente::create(['nome' => 'Bia Fictícia']);
    $a = Atendimento::create(['paciente_id' => $p->id, 'data_hora' => Fuso::agora(), 'status' => 'realizado']);
    $dados = ['paciente_id' => $p->id, 'atendimento_id' => $a->id, 'condicao' => 'depois'];
    $v = vender($this->user, 18000, $dados);

    expect(fn () => vender($this->user, 18000, $dados))->toThrow(VendaInvalida::class, 'Este atendimento já foi cobrado.')
        ->and($a->vendaAtiva->id)->toBe($v->id);

    VendaFluxo::cancelar($v, $this->user, 'Engano');
    vender($this->user, 18000, $dados);
    expect(Venda::ativas()->count())->toBe(1)->and($v->fresh()->numero)->toBe(1)->and($p->vendas()->count())->toBe(2);
});

it('a venda não muda quando o cadastro ou o atendimento mudam', function () {
    $p = Paciente::create(['nome' => 'Bia Fictícia']);
    $a = Atendimento::create(['paciente_id' => $p->id, 'data_hora' => Fuso::agora(), 'status' => 'realizado']);
    $v = vender($this->user, 15000, ['paciente_id' => $p->id, 'atendimento_id' => $a->id]);
    $antes = $v->itens[0]->only(['descricao', 'preco_unitario', 'custo_unitario', 'total']);

    $proc = Procedimento::first();
    $proc->update(['nome' => 'Outro nome', 'preco' => '999.00', 'custo' => '1.00']);
    $proc->delete();
    $a->update(['status' => StatusAtendimento::Cancelado]);
    $a->delete();

    expect($v->fresh()->itens[0]->only(array_keys($antes)))->toBe($antes)
        ->and($antes['preco_unitario'])->toBe('150.00')->and($antes['custo_unitario'])->toBe('40.00')
        ->and($v->fresh()->total)->toBe('150.00');
});

it('aceita cortesia, sem parcela nem forma', function () {
    $v = vender($this->user, 18000, ['desconto' => 18000, 'forma_pagamento_id' => null]);

    expect($v->total)->toBe('0.00')->and($v->parcelas)->toHaveCount(0)->and($v->quitada())->toBeTrue();
});

it('explica o que falta', function (array $dados, string $mensagem) {
    expect(fn () => vender($this->user, 18000, $dados))->toThrow(VendaInvalida::class, $mensagem);
    expect(Venda::count())->toBe(0);
})->with([
    [['itens' => []], 'Adicione pelo menos um item.'],
    [['desconto' => 18001], 'O desconto não pode ser maior que o total.'],
    [['forma_pagamento_id' => null], 'Escolha a forma de pagamento.'],
    [['condicao' => 'sinal', 'sinal' => 0], 'O sinal precisa ser maior que zero e menor que o total.'],
    [['condicao' => 'sinal', 'sinal' => 18000], 'O sinal precisa ser maior que zero e menor que o total.'],
    [['condicao' => 'depois', 'vezes' => 25], 'Informe de 1 a 24 parcelas.'],
    [['desconto' => -1], 'O desconto não pode ser negativo.'],
]);

it('soma itens de tipos diferentes e quantidades', function () {
    $creme = Produto::create(['descricao' => 'Creme fictício', 'unidade' => 'un', 'custo' => '20.00']);
    $v = vender($this->user, 0, ['itens' => [['tipo' => 'produto', 'id' => $creme->id, 'quantidade' => 3, 'preco' => 5050]]]);

    expect($v->total)->toBe('151.50')->and($v->itens[0]->descricao)->toBe('Creme fictício')->and($v->itens[0]->produto_id)->toBe($creme->id);
});

it('não vende o que é de outra clínica', function () {
    $alheio = comoConta(criarConta('Outra'), fn () => Procedimento::create(['nome' => 'Alheio']));

    vender($this->user, 0, ['itens' => [['tipo' => 'procedimento', 'id' => $alheio->id, 'quantidade' => 1, 'preco' => 100]]]);
})->throws(ModelNotFoundException::class);

it('cada clínica tem a sua numeração', function () {
    vender($this->user);
    $outra = criarConta('Outra');
    $v = comoConta($outra, fn () => vender(criarUsuario($outra)));

    expect($v->numero)->toBe(1)->and(vender($this->user)->numero)->toBe(2);
});

it('só cancela sem recebimento, guardando quem e por quê', function () {
    $paga = vender($this->user);
    expect(fn () => VendaFluxo::cancelar($paga, $this->user, 'x'))->toThrow(VendaInvalida::class, 'Estorne os recebimentos antes de cancelar a venda.');

    $v = vender($this->user, 18000, ['condicao' => 'depois']);
    VendaFluxo::cancelar($v, $this->user, 'Paciente desistiu');

    expect($v->fresh()->cancelada_em)->not->toBeNull()->and($v->fresh()->cancelada_por)->toBe($this->user->id)
        ->and($v->fresh()->motivo_cancelamento)->toBe('Paciente desistiu')
        ->and(Parcela::where('venda_id', $v->id)->first()->situacao())->toBe(SituacaoParcela::Cancelada)
        ->and(Parcela::emAberto()->count())->toBe(0);
});

it('recusa um total absurdo em vez de quebrar', function () {
    vender($this->user, 99_999_999_999, ['condicao' => 'depois']);
})->throws(VendaInvalida::class, 'O total está alto demais. Confira a quantidade e o preço.');
