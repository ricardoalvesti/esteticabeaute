<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exames', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('nome');
            $table->string('categoria')->nullable();
            $table->text('preparo')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['conta_id', 'nome']);
        });

        Schema::create('solicitacoes_exame', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->cascadeOnDelete();
            $table->foreignId('profissional_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('solicitada_em');
            $table->text('indicacao')->nullable();
            $table->text('observacoes')->nullable();
            $table->timestamps();

            $table->index(['conta_id', 'paciente_id']);
        });

        Schema::create('exame_solicitacao_exame', function (Blueprint $table) {
            $table->foreignId('solicitacao_exame_id')->constrained('solicitacoes_exame')->cascadeOnDelete();
            $table->foreignId('exame_id')->constrained('exames')->cascadeOnDelete();
            $table->primary(['solicitacao_exame_id', 'exame_id']);
        });

        Schema::create('resultados_exame', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->cascadeOnDelete();
            $table->foreignId('exame_id')->nullable()->constrained('exames')->nullOnDelete();
            $table->foreignId('solicitacao_exame_id')->nullable()->constrained('solicitacoes_exame')->nullOnDelete();
            $table->date('coletado_em')->nullable();
            $table->string('arquivo');
            $table->string('nome_original')->nullable();
            $table->text('observacoes')->nullable();
            $table->foreignId('enviado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['conta_id', 'paciente_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resultados_exame');
        Schema::dropIfExists('exame_solicitacao_exame');
        Schema::dropIfExists('solicitacoes_exame');
        Schema::dropIfExists('exames');
    }
};
