<?php

use App\Domain\Contas\Models\Conta;
use App\Domain\Financeiro\FormasPadrao;
use App\Support\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COM_PRECO = ['procedimentos', 'exames', 'produtos'];

    public function up(): void
    {
        foreach (self::COM_PRECO as $tabela) {
            Schema::table($tabela, function (Blueprint $table) {
                $table->decimal('preco', 12, 2)->nullable();
                $table->decimal('custo', 12, 2)->nullable();
            });
        }

        Schema::table('planos', fn (Blueprint $t) => $t->boolean('modulo_financeiro')->default(true));

        Schema::create('formas_pagamento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('nome', 60);
            $table->string('tipo', 20);
            $table->decimal('taxa_percentual', 5, 2)->default(0);
            $table->unsignedSmallInteger('dias_para_receber')->default(0);
            $table->unsignedSmallInteger('ordem')->default(0);
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['conta_id', 'nome']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            Rls::proteger('formas_pagamento');
        }

        Rls::semIsolamento(fn () => Conta::query()->get())->each(fn (Conta $conta) => FormasPadrao::criarPara($conta));
    }

    public function down(): void
    {
        Schema::dropIfExists('formas_pagamento');
        Schema::table('planos', fn (Blueprint $t) => $t->dropColumn('modulo_financeiro'));

        foreach (self::COM_PRECO as $tabela) {
            Schema::table($tabela, fn (Blueprint $t) => $t->dropColumn(['preco', 'custo']));
        }
    }
};
