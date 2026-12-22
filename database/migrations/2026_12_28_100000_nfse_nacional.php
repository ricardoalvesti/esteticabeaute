<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** O que o Emissor Nacional pede a mais: dados do Simples, indicador da operação e uma nota por código de serviço. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configuracoes_fiscais', function (Blueprint $table) {
            $table->string('apuracao_sn', 1)->nullable();
            $table->decimal('percentual_tributos_sn', 5, 2)->nullable();
            $table->unsignedSmallInteger('serie_nfse')->default(1);
        });

        foreach (['procedimentos', 'exames'] as $tabela) {
            Schema::table($tabela, fn (Blueprint $table) => $table->string('ind_operacao', 6)->nullable());
        }

        Schema::table('notas_fiscais', function (Blueprint $table) {
            $table->string('grupo', 40)->default('');
            $table->string('codigo_cancelamento', 1)->nullable();
            // Houve envio sem resposta definitiva: o governo pode ter a nota.
            $table->boolean('envio_incerto')->default(false);
            $table->dropUnique(['conta_id', 'tipo', 'serie', 'numero']);
            $table->unique(['conta_id', 'tipo', 'ambiente', 'serie', 'numero']);
        });

        Schema::table('series_fiscais', function (Blueprint $table) {
            $table->string('ambiente', 12)->default('homologacao');
            $table->dropUnique(['conta_id', 'tipo']);
            $table->unique(['conta_id', 'tipo', 'ambiente']);
        });

        DB::statement('drop index notas_venda_ativa');
        DB::statement("create unique index notas_venda_ativa on notas_fiscais (venda_id, tipo, grupo) where situacao <> 'cancelada'");
    }

    public function down(): void
    {
        DB::statement('drop index notas_venda_ativa');
        DB::statement("create unique index notas_venda_ativa on notas_fiscais (venda_id, tipo) where situacao <> 'cancelada'");

        Schema::table('series_fiscais', function (Blueprint $table) {
            $table->dropUnique(['conta_id', 'tipo', 'ambiente']);
            $table->unique(['conta_id', 'tipo']);
            $table->dropColumn('ambiente');
        });
        Schema::table('notas_fiscais', function (Blueprint $table) {
            $table->dropUnique(['conta_id', 'tipo', 'ambiente', 'serie', 'numero']);
            $table->unique(['conta_id', 'tipo', 'serie', 'numero']);
            $table->dropColumn(['grupo', 'codigo_cancelamento', 'envio_incerto']);
        });
        foreach (['procedimentos', 'exames'] as $tabela) {
            Schema::table($tabela, fn (Blueprint $table) => $table->dropColumn('ind_operacao'));
        }
        Schema::table('configuracoes_fiscais', fn (Blueprint $table) => $table->dropColumn(['apuracao_sn', 'percentual_tributos_sn', 'serie_nfse']));
    }
};
