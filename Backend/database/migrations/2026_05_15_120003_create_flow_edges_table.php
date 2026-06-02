<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flow_edges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flow_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_node_id')->constrained('flow_nodes')->cascadeOnDelete();
            $table->foreignId('target_node_id')->constrained('flow_nodes')->cascadeOnDelete();
            $table->string('source_handle', 60)->nullable();
            $table->string('condition_label', 200)->nullable();
            $table->integer('order')->default(0);
            $table->timestamps();

            $table->index(['flow_id', 'source_node_id']);
            $table->index('target_node_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flow_edges');
    }
};
