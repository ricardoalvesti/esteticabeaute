<?php

use App\Domain\Cofre\Cofre;
use App\Domain\Cofre\Models\Credencial;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Domain\Fiscal\MontaNota;
use App\Domain\Fiscal\NotaFluxo;
use App\Domain\Fiscal\SituacaoNota;
use App\Domain\Procedimentos\Models\Procedimento;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once __DIR__.'/../FiscalSupport.php';
require_once __DIR__.'/../CofreSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    Queue::fake();
    cofreDeTeste();
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
    configurarNacional();
    Cofre::guardar(Credencial::CERTIFICADO, '{}', $this->user, 'CLINICA', now()->addYears(2));
});

/** Venda de dois procedimentos; devolve a venda e os cadastros. */
function venderDois(object $teste, string $codigoA = '06.02.01', string $codigoB = '04.08.01', array $dados = []): array
{
    $procs = array_map(fn (string $c, int $i) => Procedimento::create(['nome' => "Proc $i $c ".Str::random(5), 'preco' => '100.00', 'codigo_servico' => $c,
        'nbs' => '1.2602.30.00', 'cst_ibs_cbs' => '000', 'classificacao_ibs_cbs' => '000001', 'ind_operacao' => '030101']), [$codigoA, $codigoB], [1, 2]);
    $venda = vender($teste->user, 30001, $dados + ['itens' => [
        ['tipo' => 'procedimento', 'id' => $procs[0]->id, 'quantidade' => 1, 'preco' => 20000, 'profissional_id' => null],
        ['tipo' => 'procedimento', 'id' => $procs[1]->id, 'quantidade' => 1, 'preco' => 10001, 'profissional_id' => null],
    ]]);

    return [$venda, $procs];
}

/** O que o botão "Emitir nota" faz. */
function emitirTudo(object $teste, $venda): void
{
    foreach (MontaNota::aEmitir($venda) as $pedido) {
        NotaFluxo::emitir($venda, $pedido['tipo'], '', $teste->user, $pedido['grupo']);
    }
}

it('dois códigos de serviço viram duas notas que somam o total', function () {
    [$venda] = venderDois($this, dados: ['desconto' => 1000]);
    emitirTudo($this, $venda);

    $notas = NotaFiscal::orderBy('id')->get();
    expect($notas)->toHaveCount(2)
        ->and(round($notas->sum('valor'), 2))->toBe((float) $venda->total)
        ->and($notas->pluck('numero')->all())->toBe([1, 2])
        ->and($notas[0]->itens[0]['codigo_servico'])->toBe('06.02.01')
        ->and($notas[1]->itens[0]['codigo_servico'])->toBe('04.08.01');
});

it('o mesmo código e os mesmos dados viram uma nota só', function () {
    [$venda] = venderDois($this, codigoB: '060201');
    emitirTudo($this, $venda);

    expect(NotaFiscal::count())->toBe(1)->and(NotaFiscal::first()->itens)->toHaveCount(2);
});

it('repetir não duplica, nem depois de mudar o código do cadastro', function () {
    [$venda, $procs] = venderDois($this);
    emitirTudo($this, $venda);
    emitirTudo($this, $venda);
    $procs[1]->update(['codigo_servico' => '06.02.01']);
    emitirTudo($this, $venda);

    expect(NotaFiscal::count())->toBe(2)->and(MontaNota::aEmitir($venda))->toBe([]);
});

it('a rejeitada, depois de corrigida, volta com o mesmo número', function () {
    [$venda, $procs] = venderDois($this);
    emitirTudo($this, $venda);
    $segunda = NotaFiscal::orderByDesc('id')->first();
    $segunda->update(['situacao' => SituacaoNota::Rejeitada, 'motivo' => 'código inexistente']);
    $procs[1]->update(['codigo_servico' => '05.08.01']);
    emitirTudo($this, $venda);

    expect(NotaFiscal::count())->toBe(2)
        ->and($segunda->fresh()->situacao)->toBe(SituacaoNota::Pendente)
        ->and($segunda->fresh()->numero)->toBe(2)
        ->and($segunda->fresh()->itens[0]['codigo_servico'])->toBe('05.08.01');
});

it('cancelar a venda cancela as duas pendentes', function () {
    [$venda] = venderDois($this, dados: ['condicao' => 'depois', 'forma_pagamento_id' => null]);
    emitirTudo($this, $venda);
    VendaFluxo::cancelar($venda, $this->user, 'Desistiu');

    expect(NotaFiscal::pluck('situacao')->all())->toBe([SituacaoNota::Cancelada, SituacaoNota::Cancelada]);
});

it('a numeração da produção não é gasta pelos testes', function () {
    config(['nfse.producao' => true]);
    [$venda] = venderDois($this, codigoB: '06.02.01');
    emitirTudo($this, $venda);
    ConfiguracaoFiscal::atual()->update(['ambiente' => 'producao', 'serie_nfse' => 3]);
    [$outra] = venderDois($this, codigoB: '06.02.01');
    emitirTudo($this, $outra);

    expect(NotaFiscal::orderBy('id')->get()->map(fn ($n) => [$n->ambiente, $n->serie, $n->numero])->all())
        ->toBe([['homologacao', 1, 1], ['producao', 3, 1]]);
});

it('no canal simulado continua uma nota de serviço por venda', function () {
    ConfiguracaoFiscal::atual()->update(['canal_nfse' => 'simulado']);
    [$venda] = venderDois($this);
    emitirTudo($this, $venda);

    expect(NotaFiscal::count())->toBe(1)->and(NotaFiscal::first()->grupo)->toBe('');
});
