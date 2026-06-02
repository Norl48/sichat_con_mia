<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca de "ya resumido" para los mensajes del transcript del agente IA.
 * Cuando el transcript crece y se condensa en un mensaje system de resumen,
 * los originales NO se borran (sirven para auditar/debug): se marcan con
 * summarized_at y loadTranscript los excluye. Aditiva, nullable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flow_agent_messages', function (Blueprint $table) {
            $table->timestamp('summarized_at')->nullable()->after('tokens')->index();
        });
    }

    public function down(): void
    {
        Schema::table('flow_agent_messages', function (Blueprint $table) {
            $table->dropIndex(['summarized_at']);
            $table->dropColumn('summarized_at');
        });
    }
};
