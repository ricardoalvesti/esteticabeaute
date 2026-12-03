<?php

use App\Domain\Contas\Models\Conta;
use App\Domain\Fichas\ModelosPadrao;
use App\Support\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ficha_modelos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('chave', 40)->nullable();
            $table->string('nome', 120);
            $table->string('tipo_plano', 10);
            $table->string('conjunto_regioes', 20)->default('padrao');
            $table->unsignedTinyInteger('sessoes_padrao')->default(3);
            $table->json('perguntas');
            $table->json('opcoes');
            $table->json('produtos');
            $table->text('termo_paciente');
            $table->text('termo_produto')->nullable();
            $table->text('termo_imagem')->nullable();
            $table->text('termo_profissional');
            $table->text('termo_revogacao');
            $table->unsignedInteger('versao')->default(1);
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['conta_id', 'chave']);
        });

        Schema::create('fichas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->cascadeOnDelete();
            $table->foreignId('atendimento_id')->nullable()->constrained('atendimentos')->nullOnDelete();
            $table->foreignId('ficha_modelo_id')->nullable()->constrained('ficha_modelos')->nullOnDelete();
            $table->foreignId('profissional_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('criada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('versao_anterior_id')->nullable()->constrained('fichas')->nullOnDelete();
            $table->string('status', 15)->default('rascunho');
            $table->json('copia_modelo');
            $table->json('respostas');
            $table->json('alertas');
            $table->string('opcao', 120)->nullable();
            $table->json('produto_informado')->nullable();
            $table->json('aceites')->nullable();
            $table->string('assinatura_paciente_path', 200)->nullable();
            $table->timestamp('assinada_em')->nullable();
            $table->foreignId('assinada_conduzida_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('hash', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('aparelho', 255)->nullable();
            $table->string('assinatura_profissional_path', 200)->nullable();
            $table->timestamp('finalizada_em')->nullable();
            $table->foreignId('finalizada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('conselho', 40)->nullable();
            $table->string('conselho_numero', 40)->nullable();
            $table->timestamp('revogada_em')->nullable();
            $table->string('revogacao_motivo', 500)->nullable();
            $table->string('revogacao_assinatura_path', 200)->nullable();
            $table->timestamps();

            $table->index(['conta_id', 'paciente_id']);
        });

        Schema::table('mapas_aplicacao', function (Blueprint $table) {
            $table->foreignId('ficha_id')->nullable()->constrained('fichas')->nullOnDelete();
            $table->string('unidade', 10)->default('U');
            $table->unsignedTinyInteger('sessao')->nullable();
            $table->string('conjunto_regioes', 20)->default('padrao');
            $table->json('fotos_etiquetas')->nullable();
        });

        Schema::table('procedimentos', fn (Blueprint $t) => $t->foreignId('ficha_modelo_id')->nullable()->constrained('ficha_modelos')->nullOnDelete());

        Schema::table('users', function (Blueprint $table) {
            $table->string('conselho', 40)->nullable();
            $table->string('conselho_numero', 40)->nullable();
        });

        Schema::table('contas', fn (Blueprint $t) => $t->boolean('fichas_recepcao_preenche')->default(false));

        if (DB::connection()->getDriverName() === 'pgsql') {
            Rls::proteger('ficha_modelos');
            Rls::proteger('fichas');
        }

        // Clínicas que já existem ganham os três modelos.
        Rls::semIsolamento(fn () => Conta::query()->get())->each(fn (Conta $conta) => ModelosPadrao::criarPara($conta));
    }

    public function down(): void
    {
        Schema::table('contas', fn (Blueprint $t) => $t->dropColumn('fichas_recepcao_preenche'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['conselho', 'conselho_numero']));
        Schema::table('procedimentos', fn (Blueprint $t) => $t->dropConstrainedForeignId('ficha_modelo_id'));
        Schema::table('mapas_aplicacao', function (Blueprint $t) {
            $t->dropConstrainedForeignId('ficha_id');
            $t->dropColumn(['unidade', 'sessao', 'conjunto_regioes', 'fotos_etiquetas']);
        });
        Schema::dropIfExists('fichas');
        Schema::dropIfExists('ficha_modelos');
    }
};
