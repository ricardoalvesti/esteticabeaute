<?php

use App\Domain\Financeiro\Models\Venda;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Domain\Fiscal\NotaFluxo;
use App\Domain\Fiscal\TipoNota;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Produtos\Models\Produto;
use App\Models\User;
use Illuminate\Support\Str;

require_once __DIR__.'/FinanceiroSupport.php';

function configurarFiscal(array $dados = []): ConfiguracaoFiscal
{
    return ConfiguracaoFiscal::create($dados + [
        'razao_social' => 'Clínica Fictícia Ltda', 'cnpj' => '11.222.333/0001-81', 'inscricao_municipal' => '123', 'inscricao_estadual' => '456',
        'regime' => 'simples', 'aliquota_iss' => '2.00', 'logradouro' => 'Rua das Flores', 'numero' => '10', 'bairro' => 'Centro',
        'municipio' => 'Fortaleza', 'uf' => 'CE', 'codigo_ibge' => '2304400',
    ]);
}

/** Venda com um procedimento e um produto, ambos com os códigos fiscais. */
function venderMisto(User $autor, int $servico = 20000, int $mercadoria = 10000, array $dados = []): Venda
{
    $proc = Procedimento::create(['nome' => 'Proc '.Str::random(6), 'preco' => '200.00', 'codigo_servico' => '06.02.01']);
    $prod = Produto::create(['descricao' => 'Creme '.Str::random(6), 'unidade' => 'un', 'preco' => '100.00', 'ncm' => '33049910', 'cfop' => '5102', 'csosn' => '102', 'origem' => '0']);

    return vender($autor, $servico + $mercadoria, $dados + ['itens' => [
        ['tipo' => 'procedimento', 'id' => $proc->id, 'quantidade' => 1, 'preco' => $servico, 'profissional_id' => null],
        ['tipo' => 'produto', 'id' => $prod->id, 'quantidade' => 1, 'preco' => $mercadoria, 'profissional_id' => null],
    ]]);
}

function emitir(User $autor, Venda $venda, TipoNota $tipo = TipoNota::Nfse): NotaFiscal
{
    return NotaFluxo::emitir($venda, $tipo, '', $autor)->fresh();
}
