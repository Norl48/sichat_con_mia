<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 30)->default('mercadopago');
            $table->string('external_reference', 80)->unique(); // mp_<uuid>
            $table->string('preference_id', 80)->nullable();
            $table->string('init_point', 800)->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 8)->default('MXN');
            $table->string('status', 30)->default('pending'); // pending|approved|rejected|cancelled|charged_back|expired
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->foreignId('flow_execution_id')->nullable()->constrained('flow_executions')->nullOnDelete();
            $table->unsignedBigInteger('flow_node_id')->nullable();
            $table->json('payload')->nullable(); // metadata extra (titulo, descripcion, labels aprobado/rechazado, mp_payment_id)
            $table->timestamps();

            $table->index(['contact_id', 'status']);
            $table->index(['flow_execution_id', 'status']);
            $table->index('preference_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_attempts');
    }
};
