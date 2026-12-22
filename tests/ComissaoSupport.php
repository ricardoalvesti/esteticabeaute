<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Financeiro\ComissaoFluxo;
use App\Domain\Financeiro\Comissoes;
use App\Domain\Financeiro\Models\FechamentoComissao;
use App\Domain\Financeiro\Models\RegraComissao;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Models\User;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

require_once __DIR__.'/DespesaSupport.php';
require_once __DIR__.'/FinanceiroSupport.php';

function profissional(Conta $conta): User
{
    return criarUsuario($conta, PapelUsuario::Profissional);
}

function regra(array $dados = []): RegraComissao
{
    return RegraComissao::create($dados + ['forma' => 'percentual', 'valor' => '10.00']);
}

/** Como a clínica paga comissão. */
function comoPagar(bool $noRecebimento = true, bool $taxa = false, bool $custo = false): void
{
    Conta::findOrFail(app(ContaAtual::class)->id())->update(['comissao_no_recebimento' => $noRecebimento, 'comissao_desconta_taxa' => $taxa, 'comissao_desconta_custo' => $custo]);
}

/** Venda de um procedimento (custo R$ 40,00) feito por `$prof`. */
function venderCom(User $autor, User $prof, int $preco = 10000, array $dados = [], int $quantidade = 1): Venda
{
    $p = Procedimento::create(['nome' => 'Proc '.Str::random(8), 'preco' => '100.00', 'custo' => '40.00']);

    return vender($autor, $preco, $dados + ['itens' => [['tipo' => 'procedimento', 'id' => $p->id, 'quantidade' => $quantidade, 'preco' => $preco, 'profissional_id' => $prof->id]]]);
}

/** Quanto há a pagar a `$prof`, em centavos. */
function devidoA(User $prof, ?Carbon $ate = null): int
{
    return Comissoes::pendentes($ate ?? Fuso::hoje(), $prof->id)->sum('valor');
}

function fechar(User $autor, User $prof, array $dados = []): FechamentoComissao
{
    $d = $dados + ['chave' => (string) Str::uuid(), 'ate' => Fuso::hoje(), 'vencimento' => Fuso::hoje()];

    return ComissaoFluxo::fechar($d['chave'], $prof, $d['ate'], $d['vencimento'], $autor);
}
