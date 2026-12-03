<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Os mapas já salvos foram marcados sobre o desenho vetorial: continuam nele, para os pontos não saírem do lugar.
        // Mapas novos nascem na foto (o modelo preenche).
        Schema::table('mapas_aplicacao', fn (Blueprint $t) => $t->string('desenho', 10)->default('vetor'));
    }

    public function down(): void
    {
        Schema::table('mapas_aplicacao', fn (Blueprint $t) => $t->dropColumn('desenho'));
    }
};
