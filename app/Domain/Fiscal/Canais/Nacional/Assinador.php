<?php

namespace App\Domain\Fiscal\Canais\Nacional;

use DOMDocument;
use DOMElement;
use RuntimeException;
use SensitiveParameter;

/**
 * Assinatura XMLDSig envelopada (C14N, RSA-SHA1) do elemento com o atributo Id.
 * Os algoritmos não estão fixados no XSD oficial: confira contra o ambiente de testes.
 */
class Assinador
{
    private const DSIG = 'http://www.w3.org/2000/09/xmldsig#';

    private const C14N = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';

    /** @param array{cert: string, pkey: string} $chaves em PEM */
    public static function assinar(string $xml, string $tag, #[SensitiveParameter] array $chaves): string
    {
        $doc = new DOMDocument;
        $doc->loadXML($xml);
        $alvo = $doc->getElementsByTagName($tag)->item(0);

        if (! $alvo instanceof DOMElement) {
            throw new RuntimeException('XML sem o elemento a assinar.');
        }

        $digest = base64_encode(sha1($alvo->C14N(), true));
        $assinatura = $doc->documentElement->appendChild($doc->createElementNS(self::DSIG, 'Signature'));
        $novo = fn (DOMElement $pai, string $nome, ?string $texto = null): DOMElement => $pai->appendChild($doc->createElementNS(self::DSIG, $nome, $texto ?? ''));

        $info = $novo($assinatura, 'SignedInfo');
        $novo($info, 'CanonicalizationMethod')->setAttribute('Algorithm', self::C14N);
        $novo($info, 'SignatureMethod')->setAttribute('Algorithm', self::DSIG.'rsa-sha1');
        $referencia = $novo($info, 'Reference');
        $referencia->setAttribute('URI', '#'.$alvo->getAttribute('Id'));
        $transformacoes = $novo($referencia, 'Transforms');
        $novo($transformacoes, 'Transform')->setAttribute('Algorithm', self::DSIG.'enveloped-signature');
        $novo($transformacoes, 'Transform')->setAttribute('Algorithm', self::C14N);
        $novo($referencia, 'DigestMethod')->setAttribute('Algorithm', self::DSIG.'sha1');
        $novo($referencia, 'DigestValue', $digest);

        if (! openssl_sign($info->C14N(), $valor, $chaves['pkey'], OPENSSL_ALGO_SHA1)) {
            throw new RuntimeException('Não foi possível assinar o XML.');
        }

        $novo($assinatura, 'SignatureValue', base64_encode($valor));
        $dados = $novo($novo($assinatura, 'KeyInfo'), 'X509Data');
        $novo($dados, 'X509Certificate', preg_replace('/-----[^-]+-----|\s/', '', $chaves['cert']));

        return (string) $doc->saveXML();
    }
}
