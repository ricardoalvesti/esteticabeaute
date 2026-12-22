<?php

namespace App\Domain\Fiscal;

use Illuminate\Support\Carbon;
use SensitiveParameter;

/** Lê um certificado A1 (.pfx) só para conferir a senha, o titular e a validade. */
class Certificado
{
    /** @return array{titular: string, validade: Carbon, cnpj: ?string} */
    public static function ler(#[SensitiveParameter] string $conteudo, #[SensitiveParameter] string $senha): array
    {
        while (openssl_error_string()) {
            // limpa erros antigos para o de agora ser o único
        }

        if (! openssl_pkcs12_read($conteudo, $partes, $senha)) {
            $erro = (string) openssl_error_string();

            throw new NotaInvalida(str_contains($erro, 'unsupported')
                ? 'Este certificado usa um formato antigo, que ainda não conseguimos ler. Fale com o suporte.'
                : 'Não foi possível abrir o certificado. Confira o arquivo (.pfx) e a senha.');
        }

        $dados = isset($partes['cert']) ? openssl_x509_parse($partes['cert']) : false;

        if (! isset($dados['validTo_time_t'])) {
            throw new NotaInvalida('Este arquivo não traz um certificado válido.');
        }

        $validade = Carbon::createFromTimestampUTC($dados['validTo_time_t']);

        if ($validade->isPast()) {
            throw new NotaInvalida('Este certificado venceu em '.$validade->format('d/m/Y').'.');
        }

        $titular = (string) ($dados['subject']['CN'] ?? 'Sem nome');

        // No e-CNPJ da ICP-Brasil o nome vem como "RAZAO SOCIAL:CNPJ".
        preg_match('/:([0-9A-Z]{12}[0-9]{2})$/', $titular, $achado);

        return ['titular' => $titular, 'validade' => $validade, 'cnpj' => $achado[1] ?? null];
    }
}
