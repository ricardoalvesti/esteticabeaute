<?php

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\Comissoes;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\RegraComissao;
use App\Domain\Financeiro\Models\SessaoConsumida;
use App\Domain\Financeiro\PacoteFluxo;
use App\Domain\Financeiro\RegrasComissao;
use App\Domain\Financeiro\TipoItem;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../ComissaoSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->ana = profissional($this->conta);
});

it('vale a regra mais específica', function () {
    $p = Procedimento::create(['nome' => 'Botox', 'preco' => '100.00']);
    $de = fn () => RegrasComissao::fotografia(TipoItem::Procedimento, $p->id, $this->ana->id)['valor'] ?? null;

    expect($de())->toBeNull();
    regra(['valor' => '1.00']);
    expect($de())->toBe('1.00');
    regra(['valor' => '2.00', 'profissional_id' => $this->ana->id]);
    expect($de())->toBe('2.00');
    regra(['valor' => '3.00', 'tipo_item' => 'procedimento']);
    expect($de())->toBe('3.00');
    regra(['valor' => '4.00', 'tipo_item' => 'procedimento', 'profissional_id' => $this->ana->id]);
    expect($de())->toBe('4.00');
    regra(['valor' => '5.00', 'tipo_item' => 'procedimento', 'procedimento_id' => $p->id]);
    expect($de())->toBe('5.00');
    $top = regra(['valor' => '6.00', 'tipo_item' => 'procedimento', 'procedimento_id' => $p->id, 'profissional_id' => $this->ana->id]);
    expect($de())->toBe('6.00');
    $top->update(['ativo' => false]);
    expect($de())->toBe('5.00')->and(RegrasComissao::fotografia(TipoItem::Procedimento, $p->id, null))->toBeNull()
        ->and(RegrasComissao::fotografia(TipoItem::Pacote, $p->id, $this->ana->id))->toBeNull();
});

it('recusa regra errada ou de outra clínica', function () {
    $outra = criarConta('Outra');
    $deFora = profissional($outra);

    expect(fn () => RegrasComissao::conferir(['forma' => 'percentual', 'valor' => '101']))->toThrow(VendaInvalida::class, '100%')
        ->and(fn () => RegrasComissao::conferir(['forma' => 'valor', 'valor' => '0']))->toThrow(VendaInvalida::class, 'maior que zero')
        ->and(fn () => RegrasComissao::conferir(['forma' => 'valor', 'valor' => '1', 'profissional_id' => $deFora->id]))->toThrow(VendaInvalida::class, 'não encontrad');
});

it('a venda guarda a regra do momento', function () {
    $r = regra();
    $venda = venderCom($this->user, $this->ana, dados: ['condicao' => 'agora']);
    $r->update(['valor' => '90.00']);

    expect($venda->itens->first()->comissao['valor'])->toBe('10.00')->and(devidoA($this->ana))->toBe(1000);
});

it('percentual e valor fixo, com o desconto repartido', function () {
    regra();
    venderCom($this->user, $this->ana, 10000, ['desconto' => 2000]);
    expect(devidoA($this->ana))->toBe(800);

    RegraComissao::query()->update(['forma' => 'valor', 'valor' => '7.50']);
    venderCom($this->user, $this->ana, 10000, quantidade: 3);
    expect(devidoA($this->ana))->toBe(800 + 2250);
});

it('desconta taxa e custo se a clínica marcar, sem ficar negativo', function () {
    regra();
    forma('Crédito à vista')->update(['taxa_percentual' => '5.00']);
    comoPagar(taxa: true, custo: true);
    venderCom($this->user, $this->ana, 10000, ['forma_pagamento_id' => forma('Crédito à vista')->id]);
    expect(devidoA($this->ana))->toBe(550); // 10000 - 500 de taxa - 4000 de custo

    venderCom($this->user, $this->ana, 1000);
    expect(devidoA($this->ana))->toBe(550);
});

it('libera na proporção do que entrou e fecha sem sobrar centavo', function () {
    regra(['valor' => '33.33']);
    $venda = venderCom($this->user, $this->ana, 10000, ['condicao' => 'depois', 'primeiro_vencimento' => Fuso::hoje()]);
    expect(devidoA($this->ana))->toBe(0);
    $parcela = $venda->parcelas->sole();
    $total = 0;

    foreach ([3333, 3333, 3334] as $valor) {
        VendaFluxo::receber($parcela->refresh(), $valor, forma(), Fuso::hoje(), $this->user, (string) Str::uuid());
        $total += fechar($this->user, $this->ana)->comissoes->sum(fn ($c) => (int) round($c->valor * 100));
    }

    expect($total)->toBe(3333)->and(devidoA($this->ana))->toBe(0);
});

it('quando é realizado, espera o atendimento', function () {
    regra();
    comoPagar(noRecebimento: false);
    $p = Procedimento::create(['nome' => 'Peeling', 'preco' => '100.00']);
    $a = Atendimento::create(['paciente_id' => Paciente::create(['nome' => 'Bia Fictícia'])->id, 'procedimento_id' => $p->id, 'profissional_id' => $this->ana->id, 'data_hora' => Fuso::hoje()->setTime(9, 0)]);
    vender($this->user, 10000, ['paciente_id' => $a->paciente_id, 'atendimento_id' => $a->id, 'condicao' => 'depois', 'primeiro_vencimento' => Fuso::hoje(),
        'itens' => [['tipo' => 'procedimento', 'id' => $p->id, 'quantidade' => 1, 'preco' => 10000, 'profissional_id' => $this->ana->id]]]);

    expect(devidoA($this->ana))->toBe(0);
    $a->update(['status' => StatusAtendimento::Realizado]);
    expect(devidoA($this->ana))->toBe(1000)->and(devidoA($this->ana, Fuso::hoje()->subDay()))->toBe(0);
});

it('parcela dispensada reduz e venda cancelada some', function () {
    regra();
    comoPagar(noRecebimento: false);
    $venda = venderCom($this->user, $this->ana, 10000, ['condicao' => 'depois', 'vezes' => 2, 'primeiro_vencimento' => Fuso::hoje()]);
    VendaFluxo::dispensar($venda->parcelas->first(), $this->user, 'Acordo');
    expect(devidoA($this->ana))->toBe(500);

    VendaFluxo::cancelar($venda, $this->user, 'Engano');
    expect(devidoA($this->ana))->toBe(0);
});

it('cada sessão do pacote gera a sua parte para quem atendeu', function () {
    regra();
    comoPagar(noRecebimento: false);
    $saldo = pacoteVendido($this->user, 10);
    expect(devidoA($this->ana))->toBe(0);

    $a = Atendimento::create(['paciente_id' => $saldo->paciente_id, 'procedimento_id' => $saldo->procedimento_id, 'profissional_id' => $this->ana->id, 'data_hora' => Fuso::hoje()->setTime(9, 0), 'status' => StatusAtendimento::Realizado]);
    expect(devidoA($this->ana))->toBe(1500); // 10% de R$ 150,00

    $bia = profissional($this->conta);
    $a->update(['profissional_id' => $bia->id]);
    expect(devidoA($this->ana))->toBe(0)->and(devidoA($bia))->toBe(1500);

    PacoteFluxo::desfazer(SessaoConsumida::whereNull('estornada_em')->sole(), $this->user, 'Engano');
    expect(devidoA($bia))->toBe(0);
});

it('não faz uma consulta por linha', function () {
    regra();
    $contar = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Comissoes::pendentes(Fuso::hoje());

        return count(DB::getQueryLog());
    };
    venderCom($this->user, $this->ana);
    $antes = $contar();
    venderCom($this->user, $this->ana);
    venderCom($this->user, $this->ana);

    expect($contar())->toBe($antes);
});
