<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\Models\Pacote;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\ValorExecutado;
use App\Domain\Procedimentos\Models\Procedimento;
use Illuminate\Support\Carbon;

require_once __DIR__.'/../FinanceiroSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->proc = fn (string $nome, ?string $preco = '100.00') => Procedimento::create(['nome' => $nome, 'preco' => $preco]);
});

it('reparte o desconto entre os itens', function () {
    $venda = vender($this->user, 0, ['desconto' => 3000, 'itens' => [
        ['tipo' => 'procedimento', 'id' => ($this->proc)('Um')->id, 'quantidade' => 1, 'preco' => 10000],
        ['tipo' => 'procedimento', 'id' => ($this->proc)('Dois')->id, 'quantidade' => 1, 'preco' => 5000],
    ]]);

    expect($venda->itens->map(fn ($i) => ValorExecutado::item($i, $venda))->all())->toBe([8000, 4000]);
});

it('cortesia vale zero', function () {
    $venda = vender($this->user, 5000, ['desconto' => 5000]);

    expect(ValorExecutado::item($venda->itens->sole(), $venda))->toBe(0);
});

it('divide o pacote pelas sessões', function () {
    $saldo = pacoteVendido($this->user, 10);

    expect(ValorExecutado::sessao($saldo))->toBe(15000);
});

it('no pacote misto, usa o preço avulso de cada procedimento', function (?string $avulsoB, int $a, int $b) {
    $pacote = Pacote::create(['nome' => 'Misto', 'preco' => '900.00']);
    $pacote->itens()->create(['procedimento_id' => ($this->proc)('A', '200.00')->id, 'sessoes' => 2]);
    $pacote->itens()->create(['procedimento_id' => ($this->proc)('B', $avulsoB)->id, 'sessoes' => 1]);
    $venda = vender($this->user, 0, ['itens' => [['tipo' => 'pacote', 'id' => $pacote->id, 'quantidade' => 1, 'preco' => 90000]]]);

    expect(Venda::find($venda->id)->pacotes->map(fn ($p) => ValorExecutado::sessao($p))->all())->toBe([$a, $b]);
})->with([
    'com preço' => ['500.00', 20000, 50000],
    'sem preço, por sessão' => [null, 30000, 30000],
]);
