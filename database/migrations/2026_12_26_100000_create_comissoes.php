<?php

use App\Domain\Contas\Models\Conta;
use App\Domain\Financeiro\CategoriasPadrao;
use App\Support\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABELAS = ['regras_comissao', 'fechamentos_comissao', 'comissoes'];

    public function up(): void
    {
        Schema::table('contas', function (Blueprint $table) {
            $table->boolean('comissao_no_recebimento')->default(true);
            $table->boolean('comissao_desconta_taxa')->default(false);
            $table->boolean('comissao_desconta_custo')->default(false);
        });

        Schema::create('regras_comissao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('profissional_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('tipo_item', 20)->nullable();
            $table->foreignId('procedimento_id')->nullable()->constrained('procedimentos')->cascadeOnDelete();
            $table->foreignId('exame_id')->nullable()->constrained('exames')->cascadeOnDelete();
            $table->foreignId('produto_id')->nullable()->constrained('produtos')->cascadeOnDelete();
            $table->string('forma', 12);
            $table->decimal('valor', 12, 2);
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->index(['conta_id', 'ativo']);
        });

        Schema::create('fechamentos_comissao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->uuid('chave');
            // noAction: quem tem fechamento não é excluído, e ao apagar a clínica saem juntos.
            $table->foreignId('profissional_id')->constrained('users')->noActionOnDelete();
            $table->date('ate');
            $table->decimal('total', 12, 2);
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelado_em')->nullable();
            $table->foreignId('cancelado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_cancelamento')->nullable();
            $table->timestamps();

            $table->unique(['conta_id', 'chave']);
            $table->index(['conta_id', 'profissional_id']);
        });

        Schema::create('comissoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('fechamento_id')->constrained('fechamentos_comissao')->cascadeOnDelete();
            $table->foreignId('venda_item_id')->nullable()->constrained('venda_itens')->cascadeOnDelete();
            $table->foreignId('sessao_id')->nullable()->constrained('sessoes_consumidas')->cascadeOnDelete();
            $table->string('descricao', 250);
            $table->date('data');
            $table->decimal('valor', 12, 2);
            $table->timestamps();

            $table->index('fechamento_id');
        });

        foreach (['venda_itens', 'sessoes_consumidas'] as $tabela) {
            Schema::table($tabela, fn (Blueprint $table) => $table->jsonb('comissao')->nullable());
        }

        Schema::table('despesas', fn (Blueprint $table) => $table->foreignId('fechamento_id')->nullable()->constrained('fechamentos_comissao')->noActionOnDelete());

        if (DB::connection()->getDriverName() === 'pgsql') {
            array_map(Rls::proteger(...), self::TABELAS);
        }

        Rls::semIsolamento(fn () => Conta::query()->get()->each(fn (Conta $conta) => CategoriasPadrao::criarComissoes($conta)));
    }

    public function down(): void
    {
        Schema::table('despesas', fn (Blueprint $table) => $table->dropConstrainedForeignId('fechamento_id'));
        array_map(fn ($t) => Schema::table($t, fn (Blueprint $table) => $table->dropColumn('comissao')), ['venda_itens', 'sessoes_consumidas']);
        array_map(Schema::dropIfExists(...), array_reverse(self::TABELAS));
        Schema::table('contas', fn (Blueprint $table) => $table->dropColumn(['comissao_no_recebimento', 'comissao_desconta_taxa', 'comissao_desconta_custo']));
    }
};
