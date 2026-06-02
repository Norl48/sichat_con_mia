<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_contact_microsip_clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->unique()->constrained()->cascadeOnDelete();
            $table->integer('cliente_id')->index();
            $table->string('linked_method', 20);
            $table->unsignedBigInteger('linked_by_user_id')->nullable();
            $table->foreign('linked_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->json('match_metadata')->nullable();
            $table->timestamp('linked_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_contact_microsip_clientes');
    }
};
