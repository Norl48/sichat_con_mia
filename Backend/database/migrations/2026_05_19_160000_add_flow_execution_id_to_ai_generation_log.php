<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permite agregar costos de IA por ejecucion de flujo (conversacion completa).
 * Aditivo: nueva columna nullable con FK on-delete cascade y un indice.
 * Los registros previos quedan en NULL (no rompe nada).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_generation_log', function (Blueprint $table) {
            $table->foreignId('flow_execution_id')
                ->nullable()
                ->after('flow_id')
                ->constrained('flow_executions')
                ->nullOnDelete();
            $table->index('flow_execution_id');
        });
    }

    public function down(): void
    {
        Schema::table('ai_generation_log', function (Blueprint $table) {
            $table->dropForeign(['flow_execution_id']);
            $table->dropIndex(['flow_execution_id']);
            $table->dropColumn('flow_execution_id');
        });
    }
};
