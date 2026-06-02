<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('respuestas_encuestas', function (Blueprint $table) {
            $table->unsignedBigInteger('survey_template_id')->nullable()->after('id_campaing');
            $table->string('flow_token', 64)->nullable()->unique()->after('survey_template_id');
            $table->string('status', 20)->default('pending')->after('flow_token');
            $table->timestamp('answered_at')->nullable()->after('respuesta_encuesta');

            $table->index(['survey_template_id', 'status']);
            $table->index('answered_at');
        });
    }

    public function down(): void
    {
        Schema::table('respuestas_encuestas', function (Blueprint $table) {
            $table->dropIndex(['survey_template_id', 'status']);
            $table->dropIndex(['respuestas_encuestas_answered_at_index']);
            $table->dropColumn(['survey_template_id', 'flow_token', 'status', 'answered_at']);
        });
    }
};
