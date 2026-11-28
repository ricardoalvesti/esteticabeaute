<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sintomas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('nome');
            $table->string('categoria')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['conta_id', 'nome']);
        });

        Schema::create('suplementos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('nome');
            $table->string('apresentacao')->nullable();
            $table->text('orientacoes')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['conta_id', 'nome']);
        });

        // Associação definida pela clínica: "este sintoma costuma sugerir este suplemento".
        Schema::create('sintoma_suplemento', function (Blueprint $table) {
            $table->foreignId('sintoma_id')->constrained('sintomas')->cascadeOnDelete();
            $table->foreignId('suplemento_id')->constrained('suplementos')->cascadeOnDelete();
            $table->primary(['sintoma_id', 'suplemento_id']);
        });

        Schema::create('indicacoes_suplementacao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->cascadeOnDelete();
            $table->foreignId('profissional_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('indicada_em');
            $table->text('observacoes')->nullable();
            $table->timestamps();

            $table->index(['conta_id', 'paciente_id']);
        });

        Schema::create('indicacao_sintoma', function (Blueprint $table) {
            $table->foreignId('indicacao_suplementacao_id')->constrained('indicacoes_suplementacao')->cascadeOnDelete();
            $table->foreignId('sintoma_id')->constrained('sintomas')->cascadeOnDelete();
            $table->primary(['indicacao_suplementacao_id', 'sintoma_id']);
        });

        Schema::create('indicacao_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('indicacao_suplementacao_id')->constrained('indicacoes_suplementacao')->cascadeOnDelete();
            $table->foreignId('suplemento_id')->constrained('suplementos')->cascadeOnDelete();
            $table->string('posologia')->nullable();
            $table->string('duracao')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indicacao_itens');
        Schema::dropIfExists('indicacao_sintoma');
        Schema::dropIfExists('indicacoes_suplementacao');
        Schema::dropIfExists('sintoma_suplemento');
        Schema::dropIfExists('suplementos');
        Schema::dropIfExists('sintomas');
    }
};
