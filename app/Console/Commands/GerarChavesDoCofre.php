<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class GerarChavesDoCofre extends Command
{
    protected $signature = 'es:cofre:gerar-chaves';

    protected $description = 'Gera o par de chaves mestras do cofre e mostra onde cada uma vai (não grava nada)';

    public function handle(): int
    {
        $par = sodium_crypto_box_keypair();

        $this->line('1) No .env:');
        $this->line('COFRE_CHAVE_PUBLICA='.base64_encode(sodium_crypto_box_publickey($par)));
        $this->newLine();
        $this->line('2) Num arquivo FORA da pasta do projeto (padrão ../es-segredos/cofre_privada), só com esta linha:');
        $this->line(base64_encode(sodium_crypto_box_secretkey($par)));
        $this->newLine();
        $this->warn('Guarde uma cópia do arquivo em outro lugar: sem ele, os certificados precisam ser enviados de novo.');

        return self::SUCCESS;
    }
}
