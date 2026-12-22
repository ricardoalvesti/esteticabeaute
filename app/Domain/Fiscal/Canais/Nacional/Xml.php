<?php

namespace App\Domain\Fiscal\Canais\Nacional;

use DOMDocument;
use DOMElement;

/** Montagem dos XML do Sistema Nacional NFS-e. */
class Xml
{
    public const NS = 'http://www.sped.fazenda.gov.br/nfse';

    /**
     * @param  array<string, mixed>  $filhos  nome => texto, lista de filhos ou null (não entra)
     */
    public static function montar(string $raiz, string $filho, string $id, array $filhos): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $topo = $doc->appendChild($doc->createElementNS(self::NS, $raiz));
        $topo->setAttribute('versao', '1.02');
        $info = $topo->appendChild($doc->createElementNS(self::NS, $filho));
        $info->setAttribute('Id', $id);
        self::preencher($doc, $info, $filhos);

        return (string) $doc->saveXML();
    }

    private static function preencher(DOMDocument $doc, DOMElement $pai, array $filhos): void
    {
        foreach ($filhos as $nome => $valor) {
            if ($valor === null || $valor === '' || $valor === []) {
                continue;
            }

            $no = $pai->appendChild($doc->createElementNS(self::NS, $nome));

            if (is_array($valor)) {
                self::preencher($doc, $no, $valor);
            } else {
                $no->appendChild($doc->createTextNode((string) $valor));
            }
        }
    }

    /** O leiaute só aceita caracteres do Latin-1, sem espaço sobrando. */
    public static function texto(?string $valor, int $max): ?string
    {
        $valor = strtr((string) $valor, ['“' => '"', '”' => '"', '‘' => "'", '’' => "'", '–' => '-', '—' => '-', '…' => '...']);
        $valor = preg_replace('/\s+/u', ' ', $valor) ?? '';
        $valor = preg_replace('/[^\x{20}-\x{7E}\x{A1}-\x{FF}]/u', '', $valor) ?? '';
        $valor = trim(mb_substr(trim((string) preg_replace('/ {2,}/', ' ', $valor)), 0, $max));

        return $valor === '' ? null : $valor;
    }

    public static function numeros(?string $valor): string
    {
        return (string) preg_replace('/\D/', '', (string) $valor);
    }

    /** CNPJ sem pontuação; o alfanumérico mantém as letras. */
    public static function cnpj(?string $valor): string
    {
        return strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) $valor));
    }
}
