<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('cpf', 14)->nullable());
        // Sexo define o rosto do mapa ('f' ou 'm'); pacientes antigos ficam sem.
        Schema::table('pacientes', fn (Blueprint $t) => $t->string('sexo', 1)->nullable());

        // Ficha excluída some das telas, mas o registro do consentimento é preservado.
        Schema::table('fichas', function (Blueprint $table) {
            $table->string('profissional_cpf', 14)->nullable();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('cpf'));
        Schema::table('pacientes', fn (Blueprint $t) => $t->dropColumn('sexo'));
        Schema::table('fichas', fn (Blueprint $t) => $t->dropColumn(['profissional_cpf', 'deleted_at']));
    }
};
