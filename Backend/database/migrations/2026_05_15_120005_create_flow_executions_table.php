<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flow_executions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flow_id')->constrained();
            $table->foreignId('contact_id')->nullable()->constrained();
            $table->unsignedBigInteger('current_node_id')->nullable();
            $table->foreign('current_node_id')->references('id')->on('flow_nodes')->nullOnDelete();

            $table->string('status', 30)->default('active');
            $table->string('channel', 20);
            $table->json('context')->nullable();
            $table->json('cart')->nullable();
            $table->timestamp('last_input_at')->nullable();
            $table->timestamp('paused_until')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['contact_id', 'status']);
            $table->index(['flow_id', 'status']);
            $table->index('paused_until');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flow_executions');
    }
};
