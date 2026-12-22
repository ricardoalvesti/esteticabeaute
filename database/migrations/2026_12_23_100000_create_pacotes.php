<?php

use App\Support\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABELAS = ['pacotes', 'pacote_itens', 'pacientes_pacotes', 'sessoes_consumidas'];

    public function up(): void
    {
        Schema::create('pacotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('nome', 120);
            $table->decimal('preco', 12, 2);
            $table->unsignedSmallInteger('validade_meses')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['conta_id', 'nome']);
        });

        Schema::create('pacote_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('pacote_id')->constrained('pacotes')->cascadeOnDelete();
            // noAction (e não restrict): ao apagar a clínica, os dois saem na mesma operação.
            $table->foreignId('procedimento_id')->constrained('procedimentos')->noActionOnDelete();
            $table->unsignedSmallInteger('sessoes');
            $table->timestamps();

            $table->unique(['pacote_id', 'procedimento_id']);
        });

        Schema::table('venda_itens', function (Blueprint $table) {
            $table->foreignId('pacote_id')->nullable()->after('produto_id')->constrained('pacotes')->nullOnDelete();
        });

        // O saldo do paciente: uma linha por procedimento do pacote vendido.
        Schema::create('pacientes_pacotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('venda_id')->constrained('vendas')->cascadeOnDelete();
            $table->foreignId('venda_item_id')->constrained('venda_itens')->cascadeOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->noActionOnDelete();
            $table->foreignId('procedimento_id')->nullable()->constrained('procedimentos')->nullOnDelete();
            $table->string('nome', 120);
            $table->string('procedimento_nome');
            $table->unsignedInteger('sessoes');
            $table->decimal('preco_avulso', 12, 2)->nullable(); // para repartir o valor do pacote na comissão
            $table->date('vence_em')->nullable();
            $table->timestamp('encerrado_em')->nullable();
            $table->foreignId('encerrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_encerramento')->nullable();
            $table->timestamps();

            $table->index(['paciente_id', 'procedimento_id']);
            $table->index('venda_id');
        });

        Schema::create('sessoes_consumidas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('paciente_pacote_id')->constrained('pacientes_pacotes')->cascadeOnDelete();
            $table->foreignId('atendimento_id')->nullable()->constrained('atendimentos')->nullOnDelete();
            $table->date('usada_em');
            $table->foreignId('registrada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('estornada_em')->nullable();
            $table->foreignId('estornada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_estorno')->nullable();
            $table->timestamps();

            $table->index('paciente_pacote_id');
        });

        // Um atendimento gasta no máximo uma sessão.
        DB::statement('create unique index sessoes_atendimento_ativa on sessoes_consumidas (atendimento_id) where estornada_em is null and atendimento_id is not null');

        if (DB::connection()->getDriverName() === 'pgsql') {
            array_map(Rls::proteger(...), self::TABELAS);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sessoes_consumidas');
        Schema::dropIfExists('pacientes_pacotes');
        Schema::table('venda_itens', fn (Blueprint $table) => $table->dropConstrainedForeignId('pacote_id'));
        Schema::dropIfExists('pacote_itens');
        Schema::dropIfExists('pacotes');
    }
};
