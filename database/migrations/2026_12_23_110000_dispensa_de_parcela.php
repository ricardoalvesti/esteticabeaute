<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parcelas', function (Blueprint $table) {
            $table->decimal('valor_dispensado', 12, 2)->default(0);
            $table->timestamp('dispensada_em')->nullable();
            $table->foreignId('dispensada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_dispensa')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('parcelas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dispensada_por');
            $table->dropColumn(['valor_dispensado', 'dispensada_em', 'motivo_dispensa']);
        });
    }
};
