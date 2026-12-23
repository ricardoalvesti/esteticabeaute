<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Endereço pelo CEP (ViaCEP). Só o CEP sai daqui: nada que diga de quem é. */
class BuscaCep
{
    /**
     * @return array{logradouro: ?string, bairro: ?string, municipio: string, uf: string, codigo_ibge: string}|null null = CEP não existe
     *
     * @throws RuntimeException o serviço não respondeu (não fica no cache)
     */
    public static function buscar(string $cep): ?array
    {
        $cep = (string) preg_replace('/\D/', '', $cep);

        if (strlen($cep) !== 8) {
            return null;
        }

        return Cache::get("cep:{$cep}") ?? self::consultar($cep);
    }

    private static function consultar(string $cep): ?array
    {
        try {
            $dados = Http::connectTimeout(2)->timeout(4)->acceptJson()->get("https://viacep.com.br/ws/{$cep}/json/")->throw()->json();
        } catch (Throwable) {
            throw new RuntimeException('Serviço de CEP sem resposta.');
        }

        if (is_array($dados) && filter_var($dados['erro'] ?? false, FILTER_VALIDATE_BOOL)) {
            return null;
        }

        $texto = fn (string $campo, int $max): ?string => is_string($dados[$campo] ?? null) ? (mb_substr(trim($dados[$campo]), 0, $max) ?: null) : null;
        $endereco = [
            'logradouro' => $texto('logradouro', 150), 'bairro' => $texto('bairro', 80), 'municipio' => $texto('localidade', 80),
            'uf' => $texto('uf', 2), 'codigo_ibge' => $texto('ibge', 7),
        ];

        if (! $endereco['municipio'] || ! $endereco['uf'] || ! preg_match('/^\d{7}$/', (string) $endereco['codigo_ibge'])) {
            throw new RuntimeException('Serviço de CEP respondeu fora do esperado.');
        }

        Cache::put("cep:{$cep}", $endereco, now()->addDays(30));

        return $endereco;
    }
}
