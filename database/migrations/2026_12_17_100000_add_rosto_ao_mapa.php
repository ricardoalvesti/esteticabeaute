<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rosto escolhido pela clínica para os mapas novos. Cada mapa guarda o rosto em que foi marcado.
        Schema::table('contas', fn (Blueprint $t) => $t->string('mapa_rosto', 12)->default('foto'));
        Schema::table('mapas_aplicacao', fn (Blueprint $t) => $t->string('rosto', 12)->default('foto'));
    }

    public function down(): void
    {
        Schema::table('mapas_aplicacao', fn (Blueprint $t) => $t->dropColumn('rosto'));
        Schema::table('contas', fn (Blueprint $t) => $t->dropColumn('mapa_rosto'));
    }
};
