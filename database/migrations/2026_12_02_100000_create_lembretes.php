<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Configuração por clínica. Começa desligado: a clínica escolhe ligar.
        Schema::table('contas', function (Blueprint $table) {
            $table->boolean('lembretes_ativos')->default(false);
            $table->unsignedSmallInteger('lembrete_sessao_horas')->default(24);
            $table->unsignedSmallInteger('lembrete_retorno_dias')->default(15);
            $table->boolean('lembrete_email')->default(true);
            $table->boolean('lembrete_whatsapp')->default(true);
        });

        // O paciente pode recusar lembretes.
        Schema::table('pacientes', function (Blueprint $table) {
            $table->boolean('aceita_lembretes')->default(true);
        });

        Schema::create('lembretes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->cascadeOnDelete();
            $table->foreignId('atendimento_id')->constrained('atendimentos')->cascadeOnDelete();
            $table->string('tipo', 20);   // sessao | retorno
            $table->string('canal', 20);  // email | whatsapp
            $table->text('mensagem');
            $table->string('status', 20)->default('pendente'); // pendente | enviado | falhou | ignorado
            $table->timestamp('enviado_em')->nullable();
            $table->text('erro')->nullable();
            $table->timestamps();

            // Idempotência: cada atendimento gera no máximo um lembrete de cada tipo por canal.
            $table->unique(['atendimento_id', 'tipo', 'canal']);
            $table->index(['conta_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lembretes');
        Schema::table('pacientes', fn (Blueprint $t) => $t->dropColumn('aceita_lembretes'));
        Schema::table('contas', fn (Blueprint $t) => $t->dropColumn(['lembretes_ativos', 'lembrete_sessao_horas', 'lembrete_retorno_dias', 'lembrete_email', 'lembrete_whatsapp']));
    }
};
