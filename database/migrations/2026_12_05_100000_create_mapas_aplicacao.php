<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mapas_aplicacao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->cascadeOnDelete();
            $table->foreignId('atendimento_id')->nullable()->constrained('atendimentos')->nullOnDelete();
            $table->foreignId('profissional_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('aplicada_em');
            $table->string('produto', 120)->nullable();
            $table->string('lote', 60)->nullable();
            $table->date('validade')->nullable();
            $table->decimal('frasco_unidades', 8, 2)->nullable();
            $table->decimal('diluente_ml', 6, 2)->nullable();
            // Pontos marcados no rosto: [{id, x, y, u, nome}], x/y em % do desenho.
            $table->json('pontos');
            $table->decimal('total_unidades', 8, 2)->default(0);
            $table->text('observacoes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['conta_id', 'paciente_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapas_aplicacao');
    }
};
