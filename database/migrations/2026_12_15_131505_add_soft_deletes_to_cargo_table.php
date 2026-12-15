<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega borrado lógico a `cargo`: un cargo eliminado desaparece del
     * estado de cuenta pero conserva su historial (recibos anulados, auditoría).
     */
    public function up(): void
    {
        Schema::table('cargo', function (Blueprint $table) {
            $table->softDeletes();
            $table->foreignId('eliminado_por')->nullable()->after('deleted_at')
                ->constrained('usuario')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cargo', function (Blueprint $table) {
            $table->dropConstrainedForeignId('eliminado_por');
            $table->dropSoftDeletes();
        });
    }
};
