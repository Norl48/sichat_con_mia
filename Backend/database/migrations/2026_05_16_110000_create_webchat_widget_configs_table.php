<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webchat_widget_configs', function (Blueprint $table) {
            $table->id();
            $table->string('company_slug', 60)->unique();
            $table->string('display_name', 120);
            $table->string('primary_color', 7)->default('#10b981');
            $table->string('text_color_on_primary', 7)->default('#ffffff');
            $table->string('position', 20)->default('bottom-right');
            $table->string('bubble_icon', 60)->default('chat');
            $table->string('avatar_url', 500)->nullable();
            $table->string('welcome_title', 120)->default('Necesitas ayuda?');
            $table->string('welcome_subtitle', 200)->nullable();
            $table->string('input_placeholder', 100)->default('Escribe tu mensaje...');
            $table->string('offline_message', 300)->nullable();
            $table->boolean('open_on_load')->default(false);
            $table->boolean('show_bot_typing_indicator')->default(true);
            $table->boolean('enable_sound')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webchat_widget_configs');
    }
};
