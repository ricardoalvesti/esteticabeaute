<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contas', function (Blueprint $table) {
            $table->string('logo_path')->nullable();
            // Separado do arquivo: dá para voltar à logo padrão sem perder a imagem.
            $table->boolean('usa_logo_propria')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('contas', fn (Blueprint $table) => $table->dropColumn(['logo_path', 'usa_logo_propria']));
    }
};
