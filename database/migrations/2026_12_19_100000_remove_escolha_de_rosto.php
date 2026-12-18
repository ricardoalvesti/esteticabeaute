<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // O sistema passou a ter um só rosto (fotos): a clínica não escolhe mais e o mapa não guarda o rosto.
        Schema::table('mapas_aplicacao', fn (Blueprint $t) => $t->dropColumn('rosto'));
        Schema::table('contas', fn (Blueprint $t) => $t->dropColumn('mapa_rosto'));
    }

    public function down(): void
    {
        Schema::table('contas', fn (Blueprint $t) => $t->string('mapa_rosto', 12)->default('foto'));
        Schema::table('mapas_aplicacao', fn (Blueprint $t) => $t->string('rosto', 12)->default('foto'));
    }
};
