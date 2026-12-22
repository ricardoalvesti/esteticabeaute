<?php

// Cofre de segredos das clínicas (certificado, CSC). A chave pública vai no .env; a privada é um arquivo
// que só o worker recebe (Docker secret). Gere o par com `php artisan es:cofre:gerar-chaves`.
return [
    'publica' => env('COFRE_CHAVE_PUBLICA'),
    'privada_arquivo' => env('COFRE_PRIVADA_ARQUIVO', '/run/secrets/cofre_privada'),
];
