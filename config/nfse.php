<?php

return [
    // Emissão com valor fiscal pelo Emissor Nacional. Ligue só depois de provar no ambiente de testes.
    'producao' => (bool) env('NFSE_PRODUCAO', false),

    'enderecos' => [
        'homologacao' => env('NFSE_URL_HOMOLOGACAO', 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional'),
        'producao' => env('NFSE_URL_PRODUCAO', 'https://sefin.nfse.gov.br/v2'),
    ],
];
