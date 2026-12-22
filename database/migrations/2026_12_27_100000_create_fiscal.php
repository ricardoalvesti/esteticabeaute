<?php

use App\Support\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABELAS = ['cofre_chaves', 'credenciais_fiscais', 'configuracoes_fiscais', 'series_fiscais', 'notas_fiscais', 'nota_eventos'];

    private const IBS = ['cst_ibs_cbs' => 3, 'classificacao_ibs_cbs' => 6];

    private const COLUNAS = [
        'procedimentos' => ['codigo_servico' => 20, 'nbs' => 12] + self::IBS,
        'exames' => ['codigo_servico' => 20, 'nbs' => 12] + self::IBS,
        'produtos' => ['ncm' => 8, 'cfop' => 4, 'csosn' => 4, 'origem' => 1] + self::IBS,
        'pacientes' => ['logradouro' => 150, 'numero' => 20, 'complemento' => 60, 'bairro' => 80, 'municipio' => 80, 'codigo_ibge' => 7, 'uf' => 2, 'cep' => 9],
    ];

    public function up(): void
    {
        $conta = fn (Blueprint $table) => $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
        $usuario = fn (Blueprint $table, string $coluna) => $table->foreignId($coluna)->nullable()->constrained('users')->nullOnDelete();

        Schema::create('cofre_chaves', function (Blueprint $table) use ($conta) {
            $table->id();
            $conta($table)->unique();
            $table->text('publica');
            $table->text('privada_selada');
            $table->string('mestra', 64); // impressão da chave mestra que selou
            $table->timestamps();
        });

        Schema::create('credenciais_fiscais', function (Blueprint $table) use ($conta, $usuario) {
            $table->id();
            $conta($table);
            $table->string('tipo', 20);
            $table->text('selado');
            $table->string('titular', 200)->nullable();
            $table->date('valido_ate')->nullable();
            $usuario($table, 'criada_por');
            $table->timestamp('revogada_em')->nullable();
            $usuario($table, 'revogada_por');
            $table->timestamps();

            $table->index(['conta_id', 'tipo']);
        });

        Schema::create('configuracoes_fiscais', function (Blueprint $table) use ($conta) {
            $table->id();
            $conta($table)->unique();
            foreach (['razao_social' => 150, 'cnpj' => 18, 'inscricao_municipal' => 30, 'inscricao_estadual' => 30, 'regime' => 30,
                'logradouro' => 150, 'numero' => 20, 'complemento' => 60, 'bairro' => 80, 'municipio' => 80, 'codigo_ibge' => 7, 'uf' => 2, 'cep' => 9] as $coluna => $tamanho) {
                $table->string($coluna, $tamanho)->nullable();
            }
            $table->decimal('aliquota_iss', 5, 2)->nullable();
            $table->string('ambiente', 12)->default('homologacao');
            $table->string('canal_nfse', 20)->default('simulado');
            $table->string('canal_nfce', 20)->default('simulado');
            $table->string('descricao_servico', 200)->default('Serviços de estética');
            $table->timestamps();
        });

        Schema::create('series_fiscais', function (Blueprint $table) use ($conta) {
            $table->id();
            $conta($table);
            $table->string('tipo', 8);
            $table->unsignedSmallInteger('serie')->default(1);
            $table->unsignedBigInteger('proximo_numero')->default(1);
            $table->timestamps();

            $table->unique(['conta_id', 'tipo']);
        });

        Schema::create('notas_fiscais', function (Blueprint $table) use ($conta, $usuario) {
            $table->id();
            $conta($table);
            $table->foreignId('venda_id')->constrained('vendas')->cascadeOnDelete();
            $table->string('tipo', 8);
            $table->string('canal', 20);
            $table->string('ambiente', 12);
            $table->unsignedSmallInteger('serie');
            $table->unsignedBigInteger('numero');
            $table->uuid('chave');
            $table->string('situacao', 12)->default('pendente');
            $table->decimal('valor', 12, 2);
            $table->jsonb('emitente');
            $table->jsonb('tomador');
            $table->jsonb('itens');
            $table->string('descricao', 200)->nullable();
            $table->string('chave_acesso', 60)->nullable();
            $table->string('protocolo', 60)->nullable();
            $table->string('motivo', 500)->nullable();
            $table->string('xml_path')->nullable();
            $table->timestamp('emitida_em')->nullable();
            $table->timestamp('enviada_em')->nullable();
            $table->string('motivo_cancelamento', 255)->nullable();
            $table->timestamp('cancelamento_pedido_em')->nullable();
            $table->timestamp('cancelada_em')->nullable();
            $usuario($table, 'criada_por');
            $usuario($table, 'cancelada_por');
            $table->timestamps();

            $table->unique(['conta_id', 'tipo', 'serie', 'numero']);
            $table->index(['conta_id', 'situacao']);
        });

        Schema::create('nota_eventos', function (Blueprint $table) use ($conta, $usuario) {
            $table->id();
            $conta($table);
            $table->foreignId('nota_id')->constrained('notas_fiscais')->cascadeOnDelete();
            $table->string('tipo', 20);
            $table->string('mensagem', 500)->nullable();
            $usuario($table, 'criado_por');
            $table->timestamps();

            $table->index('nota_id');
        });

        // Uma nota viva por venda e tipo.
        DB::statement("create unique index notas_venda_ativa on notas_fiscais (venda_id, tipo) where situacao <> 'cancelada'");

        foreach (self::COLUNAS as $tabela => $colunas) {
            Schema::table($tabela, function (Blueprint $table) use ($colunas, $tabela) {
                foreach ($colunas as $coluna => $tamanho) {
                    $table->string($coluna, $tamanho)->nullable();
                }

                if (in_array($tabela, ['procedimentos', 'exames'], true)) {
                    $table->decimal('aliquota_iss', 5, 2)->nullable();
                }
            });
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            array_map(Rls::proteger(...), self::TABELAS);
        }
    }

    public function down(): void
    {
        foreach (self::COLUNAS as $tabela => $colunas) {
            $remover = array_keys($colunas);
            Schema::table($tabela, fn (Blueprint $table) => $table->dropColumn(in_array($tabela, ['procedimentos', 'exames'], true) ? [...$remover, 'aliquota_iss'] : $remover));
        }

        array_map(Schema::dropIfExists(...), array_reverse(self::TABELAS));
    }
};
