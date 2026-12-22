<?php

namespace App\Domain\Fiscal\Canais\Nacional;

use App\Domain\Fiscal\NotaInvalida;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SensitiveParameter;

/**
 * A conversa com o Sefin Nacional: TLS com o certificado da clínica, só na memória.
 * Nada do que vai ou volta é registrado em log. Os nomes dos campos do JSON não estão no manual
 * publicado: vieram de biblioteca livre e precisam ser provados no ambiente de testes.
 */
class SefinClient
{
    /** @param array{cert: string, pkey: string} $chaves em PEM */
    public function __construct(private readonly string $ambiente, #[SensitiveParameter] private readonly array $chaves)
    {
        if ($ambiente === 'producao' && ! config('nfse.producao')) {
            throw new NotaInvalida('A emissão com valor fiscal ainda não está liberada neste sistema.');
        }
    }

    /** @param array{cert: string, pkey: string} $chaves */
    public static function opcoes(#[SensitiveParameter] array $chaves): array
    {
        return [
            'allow_redirects' => false,
            'curl' => [
                CURLOPT_SSLCERT_BLOB => $chaves['cadeia'] ?? $chaves['cert'], CURLOPT_SSLCERTTYPE => 'PEM',
                CURLOPT_SSLKEY_BLOB => $chaves['pkey'], CURLOPT_SSLKEYTYPE => 'PEM',
            ],
        ];
    }

    public function enviarDps(string $xmlAssinado): Response
    {
        return $this->pedido(40)->post('nfse', ['dpsXmlGZipB64' => base64_encode((string) gzencode($xmlAssinado))]);
    }

    public function enviarEvento(string $chave, string $xmlAssinado): Response
    {
        return $this->pedido(40)->post("nfse/{$chave}/eventos", ['pedidoRegistroEventoXmlGZipB64' => base64_encode((string) gzencode($xmlAssinado))]);
    }

    /** A DPS virou nota? Só 200 e 404 são respostas; o resto é "não sei". */
    public function dpsGerada(string $idDps): bool
    {
        $resposta = $this->pedido(15)->head("dps/{$idDps}");

        return match ($resposta->status()) {
            200 => true,
            404 => false,
            default => throw new RuntimeException('Consulta da DPS sem resposta: HTTP '.$resposta->status()),
        };
    }

    /** @return array{chave: string, xml: string} */
    public function notaDaDps(string $idDps): array
    {
        $chave = self::chave($this->pedido(15)->get("dps/{$idDps}"));
        $resposta = $this->pedido(15)->get("nfse/{$chave}");
        $xml = self::xml($resposta);

        if ($xml === null) {
            throw new RuntimeException('Consulta da nota sem XML: HTTP '.$resposta->status());
        }

        return ['chave' => $chave, 'xml' => $xml];
    }

    /** Só conta como registrado se vier o XML do evento desta nota. Resposta que não se entende é "não sei". */
    public function eventoRegistrado(string $chave, string $evento): bool
    {
        $resposta = $this->pedido(15)->get("nfse/{$chave}/eventos/{$evento}");

        if ($resposta->status() === 404 || ($resposta->successful() && $resposta->json() === [])) {
            return false;
        }

        $corpo = $resposta->successful() ? (array) $resposta->json() : [];

        foreach (Arr::dot($corpo) as $campo => $valor) {
            if (str_ends_with((string) $campo, 'XmlGZipB64') && is_string($valor)) {
                $xml = (string) @gzdecode((string) base64_decode($valor, true), 4_000_000);

                if (str_contains($xml, $chave) && str_contains($xml, "e{$evento}")) {
                    return true;
                }
            }
        }

        throw new RuntimeException('Consulta do evento sem resposta que se entenda: HTTP '.$resposta->status());
    }

    /** Município conveniado? Usado para testar o certificado e a conexão. */
    public function convenio(string $municipio): Response
    {
        return $this->pedido(20)->get("parametros_municipais/{$municipio}/convenio");
    }

    public static function chave(Response $resposta): string
    {
        $chave = (string) $resposta->json('chaveAcesso');

        if (! preg_match('/^[0-9A-Z]{50}$/', $chave)) {
            throw new RuntimeException('Resposta sem chave de acesso: HTTP '.$resposta->status());
        }

        return $chave;
    }

    /** O XML da nota vem compactado (GZip) e em Base64. */
    public static function xml(Response $resposta, string $campo = 'nfseXmlGZipB64'): ?string
    {
        $bytes = base64_decode((string) $resposta->json($campo), true);
        $xml = $bytes ? @gzdecode($bytes, 4_000_000) : false;

        return $xml === false || $xml === '' ? null : $xml;
    }

    /** "E0160: texto" do primeiro erro, ou null se a resposta não traz erros. */
    public static function erro(Response $resposta): ?string
    {
        $erro = $resposta->json('erros.0') ?? $resposta->json('erro.0') ?? $resposta->json('erro');

        if (! is_array($erro)) {
            return null;
        }

        $erro = array_change_key_case($erro);
        $texto = implode(': ', array_filter([$erro['codigo'] ?? null, $erro['descricao'] ?? null], 'is_string'));

        return $texto === '' ? null : $texto;
    }

    private function pedido(int $segundos): PendingRequest
    {
        return Http::baseUrl((string) config("nfse.enderecos.{$this->ambiente}"))
            ->withOptions(self::opcoes($this->chaves))
            ->acceptJson()->asJson()->connectTimeout(10)->timeout($segundos);
    }
}
