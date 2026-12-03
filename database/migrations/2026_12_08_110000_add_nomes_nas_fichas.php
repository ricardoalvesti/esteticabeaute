<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Registro legal: o nome fica na ficha mesmo que o usuário seja excluído depois.
        Schema::table('fichas', function (Blueprint $table) {
            $table->string('assinada_conduzida_nome')->nullable();
            $table->string('profissional_nome')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('fichas', fn (Blueprint $t) => $t->dropColumn(['assinada_conduzida_nome', 'profissional_nome']));
    }
};
