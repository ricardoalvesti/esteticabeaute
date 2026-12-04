<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Fichas\TipoPlano;
use App\Domain\Produtos\Models\Produto;
use App\Support\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marcas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('nome', 80);
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['conta_id', 'nome']);
        });

        Schema::create('produtos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('marca_id')->nullable()->constrained('marcas')->nullOnDelete();
            $table->string('descricao', 120);
            $table->string('unidade', 2);
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->index(['conta_id', 'unidade']);
        });

        Schema::table('ficha_modelos', fn (Blueprint $t) => $t->boolean('usa_rastreio')->default(true));

        if (DB::connection()->getDriverName() === 'pgsql') {
            Rls::proteger('marcas');
            Rls::proteger('produtos');
        }

        // Os produtos digitados nos modelos passam a existir no cadastro.
        Rls::semIsolamento(fn () => Conta::query()->get())->each(fn (Conta $conta) => app(ContaAtual::class)->comoConta($conta, function () {
            foreach (FichaModelo::all() as $modelo) {
                foreach ($modelo->produtos ?? [] as $descricao) {
                    Produto::firstOrCreate(
                        ['descricao' => mb_substr($descricao, 0, 120)],
                        ['unidade' => $modelo->tipo_plano === TipoPlano::Unidades ? 'U' : 'mL'],
                    );
                }
            }
        }));
    }

    public function down(): void
    {
        Schema::table('ficha_modelos', fn (Blueprint $t) => $t->dropColumn('usa_rastreio'));
        Schema::dropIfExists('produtos');
        Schema::dropIfExists('marcas');
    }
};
