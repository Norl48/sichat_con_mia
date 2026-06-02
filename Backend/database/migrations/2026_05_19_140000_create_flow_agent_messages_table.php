<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transcript del nodo Agente IA. Va en tabla propia (no en
 * flow_executions.context) porque el merge de context usa
 * array_replace_recursive y no puede encoger/recortar un historial creciente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flow_agent_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flow_execution_id')
                ->constrained('flow_executions')
                ->cascadeOnDelete();
            $table->string('role', 20); // system | user | assistant | tool
            $table->longText('content')->nullable();
            $table->string('tool_name', 80)->nullable();
            $table->string('tool_call_id', 80)->nullable();
            $table->json('tool_calls')->nullable(); // tool_calls que pidio el assistant
            $table->unsignedInteger('tokens')->default(0);
            $table->timestamps();

            $table->index(['flow_execution_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flow_agent_messages');
    }
};
