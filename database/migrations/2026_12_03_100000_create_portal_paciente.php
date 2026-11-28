<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Acesso por link seguro (sem senha). Só o hash do token é guardado.
        Schema::create('portal_acessos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expira_em');
            $table->timestamp('ultimo_acesso_em')->nullable();
            $table->timestamp('revogado_em')->nullable();
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['conta_id', 'paciente_id']);
        });

        Schema::table('atendimentos', function (Blueprint $table) {
            $table->timestamp('confirmado_em')->nullable();
            $table->timestamp('remarcacao_pedida_em')->nullable();
            $table->string('remarcacao_motivo', 300)->nullable();
        });

        Schema::table('resultados_exame', function (Blueprint $table) {
            $table->string('origem', 20)->default('equipe'); // equipe | paciente
            $table->timestamp('revisado_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('resultados_exame', fn (Blueprint $t) => $t->dropColumn(['origem', 'revisado_em']));
        Schema::table('atendimentos', fn (Blueprint $t) => $t->dropColumn(['confirmado_em', 'remarcacao_pedida_em', 'remarcacao_motivo']));
        Schema::dropIfExists('portal_acessos');
    }
};
