<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\DespesaFluxo;
use App\Domain\Financeiro\ExportaResultado;
use App\Domain\Financeiro\Resultado;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Inicio\PainelInicio;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../DespesaSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->mes = [Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31')];
});

it('sobrou é o recebido menos taxas menos pago, nos limites do período', function () {
    forma('Crédito à vista')->update(['taxa_percentual' => '3.00']);
    vender($this->user, 10000, ['forma_pagamento_id' => forma('Crédito à vista')->id, 'data' => Carbon::parse('2026-12-01')]);
    vender($this->user, 5000);
    $estornada = vender($this->user, 7000);
    VendaFluxo::estornar($estornada->recebimentos->sole(), $this->user, 'Engano');
    vender($this->user, 9000, ['condicao' => 'depois', 'primeiro_vencimento' => Carbon::parse('2026-12-30')]);

    lancar($this->user, ['valor' => 2000, 'pago' => ['em' => Carbon::parse('2026-12-01'), 'valor' => 2100, 'forma_id' => null]]);
    lancar($this->user, ['valor' => 500, 'pago' => ['em' => Carbon::parse('2026-11-30'), 'valor' => 500, 'forma_id' => null]]);
    lancar($this->user, ['valor' => 800, 'vencimento' => Carbon::parse('2026-12-31')]);
    DespesaFluxo::cancelar(lancar($this->user, ['valor' => 999]), $this->user, 'Engano');

    $r = Resultado::de(...$this->mes);

    expect($r['recebido'])->toBe(15000)->and($r['taxas'])->toBe(300)->and($r['pago'])->toBe(2100)->and($r['sobrou'])->toBe(12600)
        ->and($r['porForma'])->toBe(['Crédito à vista' => 10000, 'Pix' => 5000])->and($r['porCategoria'])->toBe(['Aluguel' => 2100])
        ->and($r['aReceber'])->toBe(16000)->and($r['aPagar'])->toBe(800); // o estorno reabre a parcela
});

it('o CSV abre no Excel, não vira fórmula e não leva nome de paciente', function () {
    vender($this->user, 123456);
    lancar($this->user, ['descricao' => '=HIPERLINK("x")', 'pago' => ['em' => Fuso::hoje(), 'valor' => 10000, 'forma_id' => forma()->id]]);

    ob_start();
    ExportaResultado::csv(...$this->mes)->sendContent();
    $csv = ob_get_clean();

    expect($csv)->toStartWith("\xEF\xBB\xBFData;Tipo;Descrição;Categoria;Forma;Valor;Taxa;Líquido")
        ->toContain('21/12/2026;Entrada;"Venda nº 1";;Pix;1.234,56;0,00;1.234,56')
        ->toContain("'=HIPERLINK")->not->toContain('Marina');
});

it('não faz uma consulta por linha', function () {
    $contar = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Resultado::de(...$this->mes);
        ob_start();
        ExportaResultado::csv(...$this->mes)->sendContent();
        ob_end_clean();

        return count(DB::getQueryLog());
    };
    vender($this->user);
    lancar($this->user, ['pago' => ['em' => Fuso::hoje(), 'valor' => 100, 'forma_id' => null]]);
    $antes = $contar();
    array_map(fn () => [vender($this->user), lancar($this->user, ['pago' => ['em' => Fuso::hoje(), 'valor' => 100, 'forma_id' => forma()->id]])], range(1, 3));

    expect($contar())->toBeLessThanOrEqual($antes + 1);
});

it('o Início conta contas vencidas e as dos próximos 7 dias', function () {
    lancar($this->user, ['vencimento' => Carbon::parse('2026-12-10'), 'vezes' => 2]);
    lancar($this->user, ['vencimento' => Carbon::parse('2026-12-28')]);
    lancar($this->user, ['vencimento' => Carbon::parse('2026-12-29')]);

    expect(app(PainelInicio::class)->contas())->toBe(['1 conta vencida', '1 conta vence em até 7 dias']);
});
