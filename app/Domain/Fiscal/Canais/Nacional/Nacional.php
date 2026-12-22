<?php

namespace App\Domain\Fiscal\Canais\Nacional;

use App\Domain\Cofre\Cofre;
use App\Domain\Cofre\Models\Credencial;
use App\Domain\Cofre\SegredoIndisponivel;
use App\Domain\Fiscal\EmissorFiscal;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Domain\Fiscal\NotaInvalida;
use App\Domain\Fiscal\RespostaFiscal;
use App\Domain\Fiscal\SituacaoNota;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * NFS-e direto no Emissor Nacional. Roda só no worker, que é quem abre o cofre.
 * "Rejeitada" só quando há certeza de que nada foi emitido; na dúvida, exceção (e depois a consulta).
 */
class Nacional implements EmissorFiscal
{
    public function emitir(NotaFiscal $nota): RespostaFiscal
    {
        // Sem envio anterior em aberto, um problema antes do POST é certeza de que nada saiu.
        $naoSaiu = function (string $motivo) use ($nota): RespostaFiscal {
            throw_if($nota->envio_incerto, new RuntimeException('Envio anterior sem resposta: a nota não pode ser dada como rejeitada.'));

            return new RespostaFiscal(SituacaoNota::Rejeitada, motivo: $motivo);
        };

        try {
            $chaves = self::chaves();
            $xml = Assinador::assinar(Dps::xml($nota, $nota->enviada_em->copy()->subMinute()), 'infDPS', $chaves);
            self::conferirEsquema($xml, 'DPS_v1.02.xsd');
            $cliente = new SefinClient($nota->ambiente, $chaves);
        } catch (NotaInvalida|SegredoIndisponivel $e) {
            return $naoSaiu($e->getMessage());
        } catch (Throwable $e) {
            Log::warning('Nota fiscal não pôde ser montada.', ['nota' => $nota->id, 'erro' => $e::class]);

            return $naoSaiu('Não foi possível montar a nota. Fale com o suporte.');
        }

        $resposta = $cliente->enviarDps($xml);

        if ($resposta->successful()) {
            $devolvido = SefinClient::xml($resposta) ?? throw new RuntimeException('Nota aceita sem XML.');

            return self::autorizada(SefinClient::chave($resposta), $devolvido);
        }

        $motivo = self::recusa($resposta);
        $explicada = SefinClient::erro($resposta) !== null;

        // Pode ser um envio repetido: se a DPS já virou nota e é a nossa, vale a nota.
        if ($explicada && $cliente->dpsGerada(Dps::id($nota))) {
            return self::adotar($nota, $cliente);
        }

        // "Já existe" sem a gente achar, ou porta fechada: não diz nada sobre o envio anterior.
        if (! $explicada || str_starts_with($motivo, 'E0014')) {
            return $naoSaiu($motivo);
        }

        return new RespostaFiscal(SituacaoNota::Rejeitada, motivo: $motivo);
    }

    public function consultar(NotaFiscal $nota): RespostaFiscal
    {
        $cliente = new SefinClient($nota->ambiente, self::chaves());

        return $cliente->dpsGerada(Dps::id($nota))
            ? self::adotar($nota, $cliente)
            : new RespostaFiscal(SituacaoNota::Pendente);
    }

    public function cancelar(NotaFiscal $nota): RespostaFiscal
    {
        $recusada = fn (string $motivo) => new RespostaFiscal(SituacaoNota::Autorizada, motivo: $motivo);

        try {
            $chaves = self::chaves();
            $xml = Assinador::assinar(PedidoCancelamento::xml($nota, now()->subMinute()), 'infPedReg', $chaves);
            self::conferirEsquema($xml, 'pedRegEvento_v1.02.xsd');
            $cliente = new SefinClient($nota->ambiente, $chaves);
            $resposta = $cliente->enviarEvento((string) $nota->chave_acesso, $xml);
        } catch (NotaInvalida|SegredoIndisponivel $e) {
            return $recusada($e->getMessage());
        }

        if ($resposta->successful()) {
            return new RespostaFiscal(SituacaoNota::Cancelada);
        }

        $motivo = self::recusa($resposta);

        // Cancelamento pedido duas vezes: se o evento já está lá, está cancelada.
        return $cliente->eventoRegistrado((string) $nota->chave_acesso, PedidoCancelamento::EVENTO)
            ? new RespostaFiscal(SituacaoNota::Cancelada)
            : $recusada($motivo);
    }

    /** @return array{cert: string, pkey: string} o certificado da clínica em PEM, só na memória */
    public static function chaves(): array
    {
        $credencial = Credencial::ativa(Credencial::CERTIFICADO)
            ?? throw new NotaInvalida('Envie o certificado digital na configuração fiscal.');

        $guardado = json_decode(Cofre::abrir($credencial), true);

        if (! openssl_pkcs12_read((string) base64_decode($guardado['pfx'] ?? ''), $partes, (string) ($guardado['senha'] ?? ''))) {
            throw new NotaInvalida('O certificado guardado não abriu. Envie de novo na configuração fiscal.');
        }

        // Assina só o da clínica; a conexão leva junto a cadeia que o servidor pode pedir.
        return ['cert' => $partes['cert'], 'cadeia' => implode('', [$partes['cert'], ...($partes['extracerts'] ?? [])]), 'pkey' => $partes['pkey']];
    }

    /** Recusa de verdade vira texto; erro sem explicação é "não sei" e vira exceção. */
    private static function recusa(Response $resposta): string
    {
        if (in_array($resposta->status(), [401, 403, 495, 496], true)) {
            return 'O governo recusou o certificado digital. Confira se ele é da clínica e está válido.';
        }

        $erro = $resposta->clientError() ? SefinClient::erro($resposta) : null;

        return $erro ?? throw new RuntimeException('Emissor Nacional sem resposta: HTTP '.$resposta->status());
    }

    /** A nota que o governo tem para esta DPS só é nossa se o conteúdo conferir. */
    private static function adotar(NotaFiscal $nota, SefinClient $cliente): RespostaFiscal
    {
        ['chave' => $chave, 'xml' => $xml] = $cliente->notaDaDps(Dps::id($nota));

        $nossa = self::resumo(Dps::xml($nota, now()));
        $dela = self::resumo($xml);

        if ($nossa !== $dela) {
            return new RespostaFiscal(SituacaoNota::Rejeitada,
                motivo: 'O Emissor Nacional já tem outra nota com esta série e número. Cancele esta, mude a série na configuração fiscal e emita de novo.');
        }

        return self::autorizada($chave, $xml);
    }

    /** O que identifica a nota: o código deste envio, valor, serviço e quem tomou. */
    private static function resumo(string $xml): array
    {
        $doc = new DOMDocument;
        $doc->loadXML($xml, LIBXML_NONET);
        $x = new DOMXPath($doc);
        $x->registerNamespace('n', Xml::NS);
        $texto = fn (string $caminho) => (string) $x->evaluate("string(//n:infDPS/{$caminho})");

        return [
            $texto('n:serv/n:cServ/n:cIntContrib'),
            number_format((float) $texto('n:valores/n:vServPrest/n:vServ'), 2, '.', ''),
            $texto('n:serv/n:cServ/n:cTribNac'),
            $texto('n:toma/n:CPF'),
        ];
    }

    private static function autorizada(string $chave, string $xml): RespostaFiscal
    {
        $doc = new DOMDocument;
        $numero = $doc->loadXML($xml, LIBXML_NONET) ? (string) $doc->getElementsByTagNameNS(Xml::NS, 'nNFSe')->item(0)?->textContent : '';

        return new RespostaFiscal(SituacaoNota::Autorizada, $chave, $numero ?: null, xml: $xml);
    }

    /** Valida antes de enviar. A mensagem do libxml traz o valor digitado: só o nome do campo sai daqui. */
    private static function conferirEsquema(string $xml, string $arquivo): void
    {
        $antes = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $doc = new DOMDocument;
        $doc->loadXML($xml, LIBXML_NONET);
        $valido = $doc->schemaValidate(resource_path("nfse/1.02/{$arquivo}"));
        preg_match("/Element '\{[^}]+\}(\w+)'/", (string) (libxml_get_errors()[0]->message ?? ''), $achado);

        libxml_clear_errors();
        libxml_use_internal_errors($antes);

        if (! $valido) {
            throw new NotaInvalida('Há um dado fora do padrão da nota'.(isset($achado[1]) ? " (campo {$achado[1]})" : '').'. Confira os cadastros.');
        }
    }
}
