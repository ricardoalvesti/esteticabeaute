<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Verificação "você é uma pessoa?" da Cloudflare (Turnstile). Sem as duas chaves no .env, fica desligada. */
class Turnstile
{
    public static function ligado(): bool
    {
        return filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret_key'));
    }

    /**
     * Confere no servidor a resposta que a caixa entregou (cada uma vale uma única vez).
     * Se o serviço da Cloudflare estiver fora do ar, deixa passar para não trancar a clínica do lado de fora;
     * o limite de tentativas das telas continua valendo.
     */
    public static function confere(string $resposta, ?string $ip): bool
    {
        try {
            $retorno = Http::asForm()->connectTimeout(3)->timeout(5)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('services.turnstile.secret_key'),
                'response' => $resposta,
                'remoteip' => $ip,
            ]);
        } catch (ConnectionException $erro) {
            Log::warning('Turnstile sem resposta: acesso liberado sem a verificação.', ['erro' => $erro->getMessage()]);

            return true;
        }

        if ($retorno->serverError()) {
            Log::warning('Turnstile com erro: acesso liberado sem a verificação.', ['status' => $retorno->status()]);

            return true;
        }

        if ($retorno->json('success') === true) {
            return true;
        }

        // "invalid-input-secret" aqui significa chave secreta errada no .env (ninguém consegue entrar).
        Log::notice('Turnstile recusou o acesso.', ['codigos' => $retorno->json('error-codes')]);

        return false;
    }
}
