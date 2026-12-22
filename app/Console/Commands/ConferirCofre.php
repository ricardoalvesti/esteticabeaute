<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Roda no worker: a chave privada montada combina com a pública do .env? Não mostra nenhuma das duas. */
class ConferirCofre extends Command
{
    protected $signature = 'es:cofre:conferir';

    protected $description = 'Confere (no worker) se as chaves do cofre formam um par';

    public function handle(): int
    {
        $arquivo = (string) config('cofre.privada_arquivo');
        $privada = is_file($arquivo) ? base64_decode(trim((string) file_get_contents($arquivo)), true) : false;

        if (! $privada || strlen($privada) !== SODIUM_CRYPTO_BOX_SECRETKEYBYTES) {
            $this->error('Este processo não tem uma chave privada válida.');

            return self::FAILURE;
        }

        if (! hash_equals(base64_encode(sodium_crypto_box_publickey_from_secretkey($privada)), (string) config('cofre.publica'))) {
            $this->error('A chave privada não combina com COFRE_CHAVE_PUBLICA.');

            return self::FAILURE;
        }

        $this->info('Chaves do cofre conferem.');

        return self::SUCCESS;
    }
}
