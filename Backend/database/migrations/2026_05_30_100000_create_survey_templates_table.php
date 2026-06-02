<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survey_templates', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 160);
            $table->string('description', 500)->nullable();
            $table->string('template_name', 160);
            $table->string('language_code', 16)->default('es_MX');
            $table->boolean('with_image')->default(false);
            $table->string('image_filename', 255)->nullable();
            // Estructura: [{ key: 'screen_0__0', text: '...', type: 'radio|check|rating|text|number', options: [] }]
            $table->json('questions_schema');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_templates');
    }
};
