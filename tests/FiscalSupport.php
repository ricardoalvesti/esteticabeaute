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

/** Certificado A1 de teste (autoassinado), com o CNPJ no nome como nos e-CNPJ. */
function pfxDeTeste(string $cnpj = '11222333000181', string $senha = 'segredo', int $dias = 30, bool $comCadeia = false): string
{
    $chave = openssl_pkey_new(['private_key_bits' => 2048]);
    $pedido = openssl_csr_new(['commonName' => 'CLINICA FICTICIA:'.$cnpj], $chave);
    $extras = [];

    // Um A1 de verdade traz junto os certificados da autoridade.
    if ($comCadeia) {
        $daAutoridade = openssl_pkey_new(['private_key_bits' => 2048]);
        $extras = ['extracerts' => [openssl_csr_sign(openssl_csr_new(['commonName' => 'AC FICTICIA'], $daAutoridade), null, $daAutoridade, $dias)]];
    }

    openssl_pkcs12_export(openssl_csr_sign($pedido, null, $chave, $dias), $pfx, $chave, $senha, $extras);

    return $pfx;
}

/** Configuração pronta para o canal do governo. */
function configurarNacional(array $dados = []): ConfiguracaoFiscal
{
    return configurarFiscal($dados + ['canal_nfse' => 'nacional', 'cep' => '60000-000', 'percentual_tributos_sn' => '6.00']);
}

/** Uma nota do canal do governo, montada direto (sem banco), para testar o XML. */
function notaNacional(array $emitente = [], array $tomador = [], array $item = [], array $nota = []): NotaFiscal
{
    return (new NotaFiscal)->forceFill($nota + [
        'tipo' => 'nfse', 'canal' => 'nacional', 'ambiente' => 'homologacao', 'serie' => 1, 'numero' => 7, 'descricao' => 'Serviços de estética',
        'valor' => '200.01',
        'emitente' => $emitente + ['cnpj' => '11.222.333/0001-81', 'inscricao_municipal' => null, 'regime' => 'simples', 'codigo_ibge' => '2304400',
            'apuracao_sn' => null, 'percentual_tributos_sn' => '6.00'],
        'tomador' => $tomador + ['nome' => 'Marina Fictícia', 'cpf' => '529.982.247-25', 'logradouro' => 'Rua A', 'numero' => '1', 'complemento' => null,
            'bairro' => 'Centro', 'codigo_ibge' => '2304400', 'cep' => '60000-000'],
        'itens' => [$item + ['item_id' => 1, 'codigo_servico' => '06.02.01', 'nbs' => null, 'cst_ibs_cbs' => null, 'classificacao_ibs_cbs' => null,
            'ind_operacao' => null, 'aliquota_iss' => '2.00', 'total' => 20001, 'quantidade' => 1, 'descricao' => 'Limpeza']],
    ])->setRelation('venda', new Venda(['data' => '2026-12-20']));
}
