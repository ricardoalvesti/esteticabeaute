<?php

namespace Database\Seeders;

use App\Domain\Planos\Models\Plano;
use Illuminate\Database\Seeder;

class PlanoSeeder extends Seeder
{
    /** Planos de partida (valores ilustrativos; o comercial ajusta no backoffice). */
    public function run(): void
    {
        $planos = [
            ['nome' => 'Essencial', 'preco_mensal' => 97, 'limite_usuarios' => 2, 'limite_pacientes' => 300],
            ['nome' => 'Profissional', 'preco_mensal' => 197, 'limite_usuarios' => 6, 'limite_pacientes' => 2000],
            ['nome' => 'Clínica', 'preco_mensal' => 397, 'limite_usuarios' => null, 'limite_pacientes' => null],
        ];

        foreach ($planos as $p) {
            Plano::updateOrCreate(['nome' => $p['nome']], $p + ['ativo' => true]);
        }
    }
}
