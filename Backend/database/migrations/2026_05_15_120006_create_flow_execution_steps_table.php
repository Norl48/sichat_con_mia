<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flow_execution_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flow_execution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('node_id')->nullable();
            $table->foreign('node_id')->references('id')->on('flow_nodes')->nullOnDelete();

            $table->string('node_type', 60);
            $table->string('action', 60);
            $table->json('data')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['flow_execution_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flow_execution_steps');
    }
};
