<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Modelo de protocolo da clínica: etapas com dia relativo ao início e recorrência opcional.
        Schema::create('protocolos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('nome');
            $table->text('descricao')->nullable();
            $table->unsignedSmallInteger('recorrencia_meses')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['conta_id', 'nome']);
        });

        Schema::create('protocolo_etapas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('protocolo_id')->constrained('protocolos')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordem')->default(0);
            $table->string('titulo');
            $table->foreignId('procedimento_id')->nullable()->constrained('procedimentos')->nullOnDelete();
            $table->unsignedSmallInteger('dias_apos_inicio')->default(0);
            $table->text('observacoes')->nullable();
            $table->timestamps();
        });

        // Paciente em um protocolo.
        Schema::create('acompanhamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->cascadeOnDelete();
            $table->foreignId('protocolo_id')->constrained('protocolos')->restrictOnDelete();
            $table->foreignId('profissional_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('iniciado_em');
            $table->string('status', 20)->default('ativo');
            $table->text('observacoes')->nullable();
            $table->timestamps();

            $table->index(['conta_id', 'status']);
        });

        Schema::table('atendimentos', function (Blueprint $table) {
            $table->foreignId('acompanhamento_id')->nullable()->after('procedimento_id')->constrained('acompanhamentos')->nullOnDelete();
            $table->string('etapa')->nullable()->after('acompanhamento_id');
            $table->boolean('ultima_do_protocolo')->default(false)->after('etapa');
        });
    }

    public function down(): void
    {
        Schema::table('atendimentos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('acompanhamento_id');
            $table->dropColumn(['etapa', 'ultima_do_protocolo']);
        });
        Schema::dropIfExists('acompanhamentos');
        Schema::dropIfExists('protocolo_etapas');
        Schema::dropIfExists('protocolos');
    }
};
