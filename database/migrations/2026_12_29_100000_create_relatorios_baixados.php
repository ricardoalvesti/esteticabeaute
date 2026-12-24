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
        Schema::create('relatorios_baixados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('relatorio', 40);
            $table->string('formato', 5);
            $table->date('de')->nullable();
            $table->date('ate')->nullable();
            $table->unsignedInteger('linhas');
            $table->boolean('so_iniciais')->default(false);
            $table->timestamps();

            $table->index(['conta_id', 'created_at']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            Rls::proteger('relatorios_baixados');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('relatorios_baixados');
    }
};
