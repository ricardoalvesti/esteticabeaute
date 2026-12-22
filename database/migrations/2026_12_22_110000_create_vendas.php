<?php

use App\Support\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABELAS = ['vendas', 'venda_itens', 'parcelas', 'recebimentos'];

    public function up(): void
    {
        Schema::create('vendas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->unsignedInteger('numero');
            $table->uuid('chave'); // evita venda em dobro com dois toques em Salvar
            // noAction (e não restrict): ao apagar a clínica, venda e paciente saem na mesma operação.
            $table->foreignId('paciente_id')->constrained('pacientes')->noActionOnDelete();
            $table->foreignId('atendimento_id')->nullable()->constrained('atendimentos')->nullOnDelete();
            $table->date('data');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('desconto', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->text('observacoes')->nullable();
            $table->foreignId('criada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelada_em')->nullable();
            $table->foreignId('cancelada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_cancelamento')->nullable();
            $table->timestamps();

            $table->unique(['conta_id', 'numero']);
            $table->unique(['conta_id', 'chave']);
            $table->index(['conta_id', 'data']);
            $table->index('paciente_id');
        });

        // Um atendimento tem no máximo uma venda ativa.
        DB::statement('create unique index vendas_atendimento_ativa on vendas (atendimento_id) where cancelada_em is null and atendimento_id is not null');

        Schema::create('venda_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('venda_id')->constrained('vendas')->cascadeOnDelete();
            $table->string('tipo', 20);
            $table->foreignId('procedimento_id')->nullable()->constrained('procedimentos')->nullOnDelete();
            $table->foreignId('exame_id')->nullable()->constrained('exames')->nullOnDelete();
            $table->foreignId('produto_id')->nullable()->constrained('produtos')->nullOnDelete();
            $table->foreignId('profissional_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('descricao');
            $table->unsignedSmallInteger('quantidade');
            $table->decimal('preco_unitario', 12, 2);
            $table->decimal('custo_unitario', 12, 2)->nullable();
            $table->decimal('total', 12, 2);
            $table->timestamps();

            $table->index('venda_id');
        });

        Schema::create('parcelas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('venda_id')->constrained('vendas')->cascadeOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->date('vencimento');
            $table->decimal('valor', 12, 2);
            $table->decimal('valor_recebido', 12, 2)->default(0);
            $table->timestamps();

            $table->unique(['venda_id', 'numero']);
            $table->index(['conta_id', 'vencimento']);
        });

        Schema::create('recebimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('parcela_id')->constrained('parcelas')->cascadeOnDelete();
            $table->foreignId('forma_pagamento_id')->constrained('formas_pagamento')->noActionOnDelete();
            $table->uuid('chave');
            $table->decimal('valor', 12, 2);
            $table->decimal('taxa', 12, 2)->default(0);
            $table->decimal('liquido', 12, 2);
            $table->date('recebido_em');
            $table->date('previsto_em');
            $table->foreignId('recebido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('estornado_em')->nullable();
            $table->foreignId('estornado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_estorno')->nullable();
            $table->timestamps();

            $table->unique(['conta_id', 'chave']);
            $table->index('parcela_id');
            $table->index(['conta_id', 'recebido_em']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            array_map(Rls::proteger(...), self::TABELAS);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABELAS) as $tabela) {
            Schema::dropIfExists($tabela);
        }
    }
};
