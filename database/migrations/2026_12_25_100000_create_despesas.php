<?php

use App\Domain\Contas\Models\Conta;
use App\Domain\Financeiro\CategoriasPadrao;
use App\Domain\Financeiro\DespesasDasCompras;
use App\Support\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias_despesa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('nome', 80);
            $table->string('sistema', 20)->nullable(); // 'compras': onde caem as contas das compras, mesmo se renomeada
            $table->boolean('ativo')->default(true);
            $table->unsignedSmallInteger('ordem')->default(99);
            $table->timestamps();

            $table->unique(['conta_id', 'nome']);
        });

        Schema::create('despesas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->uuid('chave');
            $table->foreignId('categoria_id')->constrained('categorias_despesa')->noActionOnDelete();
            $table->foreignId('fornecedor_id')->nullable()->constrained('fornecedores')->noActionOnDelete();
            $table->foreignId('compra_id')->nullable()->constrained('compras')->noActionOnDelete();
            $table->string('descricao', 200);
            $table->decimal('valor', 12, 2);
            $table->date('vencimento');
            $table->uuid('serie')->nullable();
            $table->unsignedSmallInteger('parcela')->default(1);
            $table->unsignedSmallInteger('parcelas')->default(1);
            $table->text('observacoes')->nullable();
            $table->foreignId('criada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->date('pago_em')->nullable();
            $table->decimal('valor_pago', 12, 2)->nullable();
            $table->foreignId('forma_pagamento_id')->nullable()->constrained('formas_pagamento')->noActionOnDelete();
            $table->foreignId('paga_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelada_em')->nullable();
            $table->foreignId('cancelada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_cancelamento')->nullable();
            $table->timestamps();

            $table->unique(['conta_id', 'chave', 'parcela']);
            $table->index(['conta_id', 'vencimento']);
            $table->index(['conta_id', 'pago_em']);
            $table->index('compra_id');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            array_map(Rls::proteger(...), ['categorias_despesa', 'despesas']);
        }

        // Clínicas que já existem: categorias de partida e as compras da 0.25.0 como contas pagas.
        Rls::semIsolamento(function () {
            Conta::query()->get()->each(fn (Conta $conta) => CategoriasPadrao::criarPara($conta));
        });
        DespesasDasCompras::criar();
    }

    public function down(): void
    {
        Schema::dropIfExists('despesas');
        Schema::dropIfExists('categorias_despesa');
    }
};
