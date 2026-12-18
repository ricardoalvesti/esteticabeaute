<?php

use App\Support\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ficha_modelos', function (Blueprint $t) {
            // Revogação passa a ser opcional no modelo.
            $t->text('termo_revogacao')->nullable()->change();
            // Agulha, cânula ou ambos.
            $t->string('instrumento', 10)->default('ambos');
            // Fundo do mapa: rosto da clínica, desenho ou foto do próprio paciente.
            $t->string('mapa_fundo', 10)->default('clinica');
            $t->boolean('permite_desenho')->default(false);
            $t->boolean('permite_fotos')->default(false);
        });

        Schema::table('mapas_aplicacao', function (Blueprint $t) {
            $t->string('foto_fundo_path', 200)->nullable();
            $t->json('tracos')->nullable();
            $t->json('fotos')->nullable();
        });

        Schema::create('mensagens_prontas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('nome', 80);
            $table->string('tipo', 20)->default('livre');
            $table->text('texto');
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            Rls::proteger('mensagens_prontas');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mensagens_prontas');
        Schema::table('mapas_aplicacao', fn (Blueprint $t) => $t->dropColumn(['foto_fundo_path', 'tracos', 'fotos']));
        Schema::table('ficha_modelos', fn (Blueprint $t) => $t->dropColumn(['instrumento', 'mapa_fundo', 'permite_desenho', 'permite_fotos']));
    }
};
