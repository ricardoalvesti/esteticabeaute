<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PlanoSeeder::class,
            PlataformaSeeder::class,
        ]);

        // Clínica de demonstração: só em ambiente local, para conhecer o sistema com dados de exemplo.
        if (app()->environment('local') && config('es.demo_clinica')) {
            $this->call(DemoClinicaSeeder::class);
        }
    }
}
