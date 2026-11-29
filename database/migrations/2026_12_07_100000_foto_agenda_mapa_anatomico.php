<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Foto do paciente: arquivo no disco privado "docs" e o momento em que o paciente autorizou o uso da imagem.
        Schema::table('pacientes', function (Blueprint $table) {
            $table->string('foto_path', 200)->nullable();
            $table->timestamp('foto_autorizada_em')->nullable();
            $table->timestamp('foto_atualizada_em')->nullable();
        });

        // Configuração da agenda por clínica: primeiro dia da semana (0 = domingo, 1 = segunda) e horário de funcionamento.
        Schema::table('contas', function (Blueprint $table) {
            $table->unsignedTinyInteger('agenda_inicio_semana')->default(0);
            $table->unsignedTinyInteger('agenda_hora_inicio')->default(8);
            $table->unsignedTinyInteger('agenda_hora_fim')->default(18);
        });

        // Mapa anatômico: desenho feminino/masculino e rastreio do produto (até 3 etiquetas com lote e validade).
        Schema::table('mapas_aplicacao', function (Blueprint $table) {
            $table->string('sexo', 1)->default('f');
            $table->json('rastreio')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mapas_aplicacao', fn (Blueprint $t) => $t->dropColumn(['sexo', 'rastreio']));
        Schema::table('contas', fn (Blueprint $t) => $t->dropColumn(['agenda_inicio_semana', 'agenda_hora_inicio', 'agenda_hora_fim']));
        Schema::table('pacientes', fn (Blueprint $t) => $t->dropColumn(['foto_path', 'foto_autorizada_em', 'foto_atualizada_em']));
    }
};
