<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pacientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('nome');
            $table->string('cpf', 14)->nullable();
            $table->date('data_nascimento')->nullable();
            $table->string('telefone', 20)->nullable();
            $table->string('email')->nullable();
            $table->text('alergias')->nullable();
            $table->text('medicamentos')->nullable();
            $table->text('observacoes')->nullable();
            $table->timestamp('aceite_lgpd_em')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['conta_id', 'nome']);
            $table->unique(['conta_id', 'cpf']);
        });

        Schema::create('procedimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('nome');
            $table->unsignedSmallInteger('duracao_minutos')->default(60);
            $table->unsignedSmallInteger('intervalo_manutencao_meses')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['conta_id', 'nome']);
        });

        Schema::create('atendimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->cascadeOnDelete();
            $table->foreignId('procedimento_id')->nullable()->constrained('procedimentos')->nullOnDelete();
            $table->foreignId('profissional_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('data_hora');
            $table->string('status', 20)->default('agendado');
            $table->text('observacoes')->nullable();
            $table->date('retorno_previsto_em')->nullable();
            $table->timestamps();

            $table->index(['conta_id', 'data_hora']);
            $table->index(['conta_id', 'retorno_previsto_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('atendimentos');
        Schema::dropIfExists('procedimentos');
        Schema::dropIfExists('pacientes');
    }
};
