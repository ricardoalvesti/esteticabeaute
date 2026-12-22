<?php

/** Chaves mestras de teste: a privada num arquivo temporário, como no worker. */
function cofreDeTeste(): void
{
    $par = sodium_crypto_box_keypair();
    $arquivo = tempnam(sys_get_temp_dir(), 'cofre');
    file_put_contents($arquivo, base64_encode(sodium_crypto_box_secretkey($par)));
    config(['cofre.publica' => base64_encode(sodium_crypto_box_publickey($par)), 'cofre.privada_arquivo' => $arquivo]);
}
