<?php

namespace Database\Seeders;

use App\Domain\Plataforma\Models\AdministradorPlataforma;
use Illuminate\Database\Seeder;

class PlataformaSeeder extends Seeder
{
    /** Cria o administrador do backoffice. Idempotente; a senha só é definida se ainda não existir. */
    public function run(): void
    {
        $email = config('es.plataforma.email');
        $senha = config('es.plataforma.senha_inicial');

        if (blank($senha)) {
            $this->command?->warn('PLATAFORMA_SENHA_INICIAL vazia: administrador da plataforma não criado.');

            return;
        }

        AdministradorPlataforma::firstOrCreate(
            ['email' => $email],
            ['name' => config('es.plataforma.nome'), 'password' => $senha],
        );
    }
}
