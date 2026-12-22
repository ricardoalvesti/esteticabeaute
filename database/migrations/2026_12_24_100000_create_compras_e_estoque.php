<?php

use App\Support\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABELAS = ['fornecedores', 'compras', 'compra_itens', 'estoque_lotes', 'estoque_movimentos'];

    public function up(): void
    {
        Schema::table('contas', fn (Blueprint $table) => $table->boolean('controla_estoque')->default(false));

        Schema::table('produtos', function (Blueprint $table) {
            $table->decimal('conteudo', 12, 2)->nullable(); // quanto vem em cada embalagem, na unidade do produto
            $table->timestamp('controla_estoque_desde')->nullable();
            $table->decimal('estoque_minimo', 12, 2)->nullable();
        });

        Schema::create('fornecedores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('nome', 120);
            $table->string('documento', 20)->nullable();
            $table->string('telefone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('observacoes')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['conta_id', 'nome']);
        });

        Schema::create('compras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->uuid('chave');
            $table->foreignId('fornecedor_id')->constrained('fornecedores')->noActionOnDelete();
            $table->date('data');
            $table->string('nota_numero', 60)->nullable();
            $table->decimal('total', 12, 2);
            $table->text('observacoes')->nullable();
            $table->foreignId('criada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelada_em')->nullable();
            $table->foreignId('cancelada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_cancelamento')->nullable();
            $table->timestamps();

            $table->unique(['conta_id', 'chave']);
            $table->index(['conta_id', 'data']);
            $table->index('fornecedor_id');
        });

        Schema::create('compra_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('compra_id')->constrained('compras')->cascadeOnDelete();
            $table->foreignId('produto_id')->constrained('produtos')->noActionOnDelete();
            $table->string('descricao');
            $table->unsignedInteger('quantidade'); // embalagens
            $table->decimal('custo_unitario', 12, 2);
            $table->decimal('total', 12, 2);
            $table->decimal('conteudo', 12, 2);
            $table->string('lote', 60)->nullable();
            $table->date('validade')->nullable();
            $table->decimal('custo_anterior', 12, 2)->nullable(); // para voltar se a compra for cancelada
            $table->timestamps();

            $table->index('compra_id');
            $table->index('produto_id');
        });

        Schema::table('venda_itens', fn (Blueprint $table) => $table->foreignId('compra_item_id')->nullable()->constrained('compra_itens')->nullOnDelete());

        Schema::create('estoque_lotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('produto_id')->constrained('produtos')->noActionOnDelete();
            $table->foreignId('compra_item_id')->nullable()->constrained('compra_itens')->nullOnDelete();
            $table->string('lote', 60)->nullable();
            $table->date('validade')->nullable();
            $table->decimal('quantidade', 12, 2);
            $table->decimal('custo_total', 12, 2)->nullable();
            $table->timestamps();

            $table->index('produto_id');
        });

        Schema::create('estoque_movimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('produto_id')->constrained('produtos')->noActionOnDelete();
            $table->foreignId('estoque_lote_id')->nullable()->constrained('estoque_lotes')->noActionOnDelete();
            $table->string('tipo', 20);
            $table->decimal('quantidade', 12, 2); // entrada positiva, saída negativa
            $table->decimal('custo', 12, 2)->nullable();
            $table->date('dia');
            $table->foreignId('venda_item_id')->nullable()->constrained('venda_itens')->nullOnDelete();
            $table->foreignId('mapa_aplicacao_id')->nullable()->constrained('mapas_aplicacao')->nullOnDelete();
            $table->string('pedido')->nullable(); // o que o mapa pediu, para saber se mudou
            $table->string('lote_informado', 60)->nullable();
            $table->string('motivo')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('estornado_em')->nullable();
            $table->foreignId('estornado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_estorno')->nullable();
            $table->timestamps();

            $table->index(['produto_id', 'estornado_em']);
            $table->index('estoque_lote_id');
            $table->index('venda_item_id');
            $table->index('mapa_aplicacao_id');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            array_map(Rls::proteger(...), self::TABELAS);
        }
    }

    public function down(): void
    {
        Schema::table('venda_itens', fn (Blueprint $table) => $table->dropConstrainedForeignId('compra_item_id'));

        foreach (array_reverse(self::TABELAS) as $tabela) {
            Schema::dropIfExists($tabela);
        }

        Schema::table('produtos', fn (Blueprint $table) => $table->dropColumn(['conteudo', 'controla_estoque_desde', 'estoque_minimo']));
        Schema::table('contas', fn (Blueprint $table) => $table->dropColumn('controla_estoque'));
    }
};
