<?php

use App\Domain\Fiscal\Canais\Nacional\Assinador;
use App\Domain\Fiscal\Canais\Nacional\Dps;
use App\Domain\Fiscal\Canais\Nacional\PedidoCancelamento;
use App\Domain\Fiscal\Models\NotaFiscal;
use Illuminate\Support\Carbon;

require_once __DIR__.'/../FiscalSupport.php';

function chavesDeTeste(): array
{
    openssl_pkcs12_read(pfxDeTeste(), $partes, 'segredo');

    return ['cert' => $partes['cert'], 'pkey' => $partes['pkey']];
}

/** Erros do XSD oficial ('' quando o XML é válido). */
function errosXsd(string $xml, string $arquivo): string
{
    libxml_use_internal_errors(true);
    libxml_clear_errors();
    $doc = new DOMDocument;
    $doc->loadXML($xml);
    $ok = $doc->schemaValidate(resource_path("nfse/1.02/$arquivo"));
    $erros = collect(libxml_get_errors())->pluck('message')->map('trim')->join(' | ');
    libxml_use_internal_errors(false);

    return $ok ? '' : $erros;
}

function xpathDps(string $xml): DOMXPath
{
    $doc = new DOMDocument;
    $doc->loadXML($xml);
    $x = new DOMXPath($doc);
    $x->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

    return $x;
}

function valor(string $xml, string $caminho): ?string
{
    $nos = xpathDps($xml)->query('//'.implode('/', array_map(fn ($p) => "n:$p", explode('/', $caminho))));

    return $nos->length ? $nos->item(0)->textContent : null;
}

function dpsAssinada(NotaFiscal $nota, ?array $chaves = null): string
{
    return Assinador::assinar(Dps::xml($nota, Carbon::parse('2026-12-22 13:00:00', 'UTC')), 'infDPS', $chaves ?? chavesDeTeste());
}

it('o identificador da DPS tem as 45 posições', function () {
    expect(Dps::id(notaNacional()))->toBe('DPS'.'2304400'.'2'.'11222333000181'.'00001'.'000000000000007')->toHaveLength(45);
});

it('a DPS assinada passa no XSD oficial', function (array $emitente, array $tomador, array $item) {
    $xml = dpsAssinada(notaNacional($emitente, $tomador, $item));

    expect(errosXsd($xml, 'DPS_v1.02.xsd'))->toBe('');
})->with([
    'ME/EPP com tomador' => [[], [], []],
    'MEI sem CPF' => [['regime' => 'mei'], ['cpf' => null], []],
    'regime normal com IBS/CBS' => [['regime' => 'normal', 'inscricao_municipal' => '12345'], [], ['nbs' => '1.2602.30.00', 'cst_ibs_cbs' => '000', 'classificacao_ibs_cbs' => '000001', 'ind_operacao' => '030101']],
    'tomador sem endereço' => [[], ['cep' => null], []],
    'texto com símbolos e emoji' => [[], ['nome' => "  Ana “Bia” & <Filhos> 😀\n Souza  "], []],
]);

it('leva os dados certos', function () {
    $xml = dpsAssinada(notaNacional());

    expect(valor($xml, 'tpAmb'))->toBe('2')
        ->and(valor($xml, 'dhEmi'))->toBe('2026-12-22T10:00:00-03:00')
        ->and(valor($xml, 'dCompet'))->toBe('2026-12-20')
        ->and(valor($xml, 'cServ/cTribNac'))->toBe('060201')
        ->and(valor($xml, 'vServPrest/vServ'))->toBe('200.01')
        ->and(valor($xml, 'toma/CPF'))->toBe('52998224725')
        ->and(valor($xml, 'prest/xNome'))->toBeNull()
        ->and(valor($xml, 'prest/IM'))->toBeNull()
        ->and(valor($xml, 'tribMun/pAliq'))->toBeNull()
        ->and(valor($xml, 'IBSCBS'))->toBeNull();
});

it('segue o regime nos campos do Simples', function (string $regime, string $op, ?string $apuracao, ?string $percentual, ?string $indicador) {
    $xml = dpsAssinada(notaNacional(['regime' => $regime]));

    expect([valor($xml, 'regTrib/opSimpNac'), valor($xml, 'regTrib/regApTribSN'), valor($xml, 'totTrib/pTotTribSN'), valor($xml, 'totTrib/indTotTrib')])
        ->toBe([$op, $apuracao, $percentual, $indicador]);
})->with([
    ['mei', '2', null, null, '0'],
    ['simples', '3', '1', '6.00', null],
    ['simples_excesso', '3', '2', '6.00', null],
    ['normal', '1', null, null, '0'],
]);

it('o nome com símbolos continua legível', function () {
    $xml = dpsAssinada(notaNacional(tomador: ['nome' => "Ana “Bia” & <Filhos> 😀\n Souza"]));

    expect(valor($xml, 'toma/xNome'))->toBe('Ana "Bia" & <Filhos> Souza');
});

it('a assinatura confere com o certificado e quebra se o XML mudar', function () {
    $chaves = chavesDeTeste();
    $confere = function (string $xml) use ($chaves): bool {
        $x = xpathDps($xml);
        $x->registerNamespace('d', 'http://www.w3.org/2000/09/xmldsig#');
        $alvo = $x->query('//n:infDPS')->item(0);
        $assinado = $x->query('//d:SignedInfo')->item(0);
        $digest = base64_encode(sha1($alvo->C14N(), true));

        return $x->query('//d:DigestValue')->item(0)->textContent === $digest
            && $x->query('//d:Reference')->item(0)->getAttribute('URI') === '#'.$alvo->getAttribute('Id')
            && openssl_verify($assinado->C14N(), base64_decode($x->query('//d:SignatureValue')->item(0)->textContent), $chaves['cert'], OPENSSL_ALGO_SHA1) === 1;
    };
    $xml = dpsAssinada(notaNacional(), $chaves);

    expect($confere($xml))->toBeTrue()->and($confere(str_replace('200.01', '900.01', $xml)))->toBeFalse();
});

it('o pedido de cancelamento passa no XSD oficial', function () {
    $chave = '2304400'.'2'.'1'.'11222333000181'.str_repeat('0', 26).'1';
    $nota = notaNacional(nota: ['chave_acesso' => substr(str_pad($chave, 50, '0'), 0, 50), 'motivo_cancelamento' => 'O serviço não foi prestado', 'codigo_cancelamento' => '2']);
    $xml = Assinador::assinar(PedidoCancelamento::xml($nota, Carbon::parse('2026-12-22 13:00:00', 'UTC')), 'infPedReg', chavesDeTeste());

    expect(errosXsd($xml, 'pedRegEvento_v1.02.xsd'))->toBe('')
        ->and(valor($xml, 'e101101/cMotivo'))->toBe('2')
        ->and(valor($xml, 'e101101/xMotivo'))->toBe('O serviço não foi prestado')
        ->and(valor($xml, 'CNPJAutor'))->toBe('11222333000181');
});
