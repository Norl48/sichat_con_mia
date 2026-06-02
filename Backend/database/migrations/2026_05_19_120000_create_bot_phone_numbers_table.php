<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_phone_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('label', 60);
            $table->string('display_number', 30);
            $table->string('phone_number_id', 50)->unique();
            $table->string('whatsapp_business_account_id', 50)->nullable();
            $table->string('app_id', 50)->nullable();
            $table->text('access_token_encrypted');
            $table->string('verify_token', 100)->nullable();
            $table->string('api_version', 20)->default('v20.0');

            $table->boolean('is_active')->default(true);
            $table->boolean('is_primary')->default(false);
            $table->json('settings')->nullable();

            $table->timestamp('last_message_at')->nullable();
            $table->unsignedInteger('messages_count')->default(0);
            $table->timestamps();

            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_phone_numbers');
    }
};
