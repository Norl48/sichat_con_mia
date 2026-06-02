<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('microsip_authorization_requests', function (Blueprint $table) {
            $table->string('ip_respuesta', 45)->nullable()->after('user_agent');
            $table->string('user_agent_respuesta')->nullable()->after('ip_respuesta');
        });
    }

    public function down(): void
    {
        Schema::table('microsip_authorization_requests', function (Blueprint $table) {
            $table->dropColumn(['ip_respuesta', 'user_agent_respuesta']);
        });
    }
};
