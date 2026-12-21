<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ficha_modelos', function (Blueprint $t) {
            $t->boolean('usa_mapa')->default(true);
        });

        // Ajuste feito só nesta ficha; nulo = vale o que o modelo dizia quando ela foi criada.
        Schema::table('fichas', function (Blueprint $t) {
            $t->boolean('usa_mapa')->nullable();
            // Só para modelo "Sem plano" que ganhou o mapa: U ou mL.
            $t->string('mapa_unidade', 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('fichas', fn (Blueprint $t) => $t->dropColumn(['usa_mapa', 'mapa_unidade']));
        Schema::table('ficha_modelos', fn (Blueprint $t) => $t->dropColumn('usa_mapa'));
    }
};
