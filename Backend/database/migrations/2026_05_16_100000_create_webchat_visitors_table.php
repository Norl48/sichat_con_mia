<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webchat_visitors', function (Blueprint $table) {
            $table->id();
            $table->uuid('visitor_uuid')->unique();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('origin', 255)->nullable()->index();
            $table->string('referer_url', 500)->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('language', 10)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('first_seen_at')->useCurrent();
            $table->timestamp('last_seen_at')->useCurrent();
            $table->timestamp('identified_at')->nullable();
            $table->string('identified_email', 191)->nullable();
            $table->string('identified_name', 191)->nullable();
            $table->timestamps();

            $table->index('last_seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webchat_visitors');
    }
};
