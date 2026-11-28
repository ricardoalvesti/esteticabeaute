<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A clínica define, por suplemento, quais palavras (alergia/medicamento) merecem atenção e o recado.
        Schema::table('suplementos', function (Blueprint $table) {
            $table->text('termos_alerta')->nullable();
            $table->string('aviso_alerta', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('suplementos', function (Blueprint $table) {
            $table->dropColumn(['termos_alerta', 'aviso_alerta']);
        });
    }
};
