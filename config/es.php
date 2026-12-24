<?php

return [
    // Administrador da plataforma (backoffice), criado pelo seeder.
    'plataforma' => [
        'nome' => env('PLATAFORMA_NOME', 'Administrador Harmonisys'),
        'email' => env('PLATAFORMA_EMAIL', 'admin@es.local'),
        'senha_inicial' => env('PLATAFORMA_SENHA_INICIAL'),
    ],

    // Clínica de demonstração (somente ambiente local).
    'demo_clinica' => (bool) env('DEMO_CLINICA', false),
];
