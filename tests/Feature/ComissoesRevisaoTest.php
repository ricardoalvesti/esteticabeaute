<?php

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\CategoriasPadrao;
use App\Domain\Financeiro\Models\CategoriaDespesa;
use App\Domain\Financeiro\Models\Pacote;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Support\Fuso;
use Illuminate\Support\Carbon;

require_once __DIR__.'/../ComissaoSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->ana = profissional($this->conta);
});

function sessaoDe($saldo, $prof, Carbon $dia): Atendimento
{
    return Atendimento::create(['paciente_id' => $saldo->paciente_id, 'procedimento_id' => $saldo->procedimento_id, 'profissional_id' => $prof->id, 'data_hora' => $dia->copy()->setTime(9, 0), 'status' => StatusAtendimento::Realizado]);
}

it('sessão feita depois da data final não entra', function () {
    regra();
    $saldo = pacoteVendido($this->user, 10, ['data' => Fuso::hoje()->subDays(5)]); // pago antes da data final
    sessaoDe($saldo, $this->ana, Fuso::hoje());

    expect(devidoA($this->ana, Fuso::hoje()->subDay()))->toBe(0)->and(devidoA($this->ana))->toBe(1500);
});

it('data final antiga não inventa desconto', function () {
    regra();
    $this->travelTo(Carbon::parse('2026-11-10 15:00'));
    venderCom($this->user, $this->ana);
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    venderCom($this->user, $this->ana);
    fechar($this->user, $this->ana);

    expect(devidoA($this->ana, Carbon::parse('2026-11-30')))->toBe(0);
});

it('excluir o atendimento não libera a comissão', function () {
    regra();
    comoPagar(noRecebimento: false);
    $p = Procedimento::create(['nome' => 'Peeling', 'preco' => '100.00']);
    $a = Atendimento::create(['paciente_id' => Paciente::create(['nome' => 'Bia Fictícia'])->id, 'procedimento_id' => $p->id, 'profissional_id' => $this->ana->id, 'data_hora' => Fuso::hoje()->setTime(9, 0)]);
    vender($this->user, 10000, ['paciente_id' => $a->paciente_id, 'atendimento_id' => $a->id,
        'itens' => [['tipo' => 'procedimento', 'id' => $p->id, 'quantidade' => 1, 'preco' => 10000, 'profissional_id' => $this->ana->id]]]);
    $a->delete();

    expect(devidoA($this->ana))->toBe(0);
});

it('quem só fez sessões não é excluído da equipe', function () {
    regra();
    sessaoDe(pacoteVendido($this->user, 10), $this->ana, Fuso::hoje());

    expect(Venda::temRegistroDe($this->ana))->toBeTrue();
});

it('pacote vendido antes da primeira regra não gera comissão', function () {
    $saldo = pacoteVendido($this->user, 10);
    $this->travel(1)->hours();
    regra();
    sessaoDe($saldo, $this->ana, Fuso::hoje());

    expect(devidoA($this->ana))->toBe(0);
});

it('a atualização não recria categoria que a clínica renomeou', function () {
    CategoriaDespesa::where('nome', 'Aluguel')->update(['nome' => 'Aluguel da sala']);
    CategoriaDespesa::where('sistema', 'comissoes')->delete();

    CategoriasPadrao::criarComissoes($this->conta);

    expect(CategoriaDespesa::where('nome', 'Aluguel')->exists())->toBeFalse()->and(CategoriaDespesa::where('sistema', 'comissoes')->sole()->nome)->toBe('Comissões');
});

it('venda muito alta não derruba a tela', function () {
    regra();
    venderCom($this->user, $this->ana, 5_000_000_000);

    expect(devidoA($this->ana))->toBe(500_000_000);
});

it('procedimento sem preço no pacote também paga', function () {
    regra();
    $comPreco = Procedimento::create(['nome' => 'Com preço', 'preco' => '100.00']);
    $sem = Procedimento::create(['nome' => 'Sem preço']);
    $pacote = Pacote::create(['nome' => 'Misto', 'preco' => '1000.00']);
    $pacote->itens()->create(['procedimento_id' => $comPreco->id, 'sessoes' => 5]);
    $pacote->itens()->create(['procedimento_id' => $sem->id, 'sessoes' => 5]);
    $venda = vender($this->user, 0, ['itens' => [['tipo' => 'pacote', 'id' => $pacote->id, 'quantidade' => 1, 'preco' => 100000]]]);
    sessaoDe($venda->pacotes->firstWhere('procedimento_id', $sem->id), $this->ana, Fuso::hoje());

    expect(devidoA($this->ana))->toBe(1000);
});
