<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('ultimo_mensaje_id')->nullable()->after('ultimo_mensaje');
            $table->unsignedBigInteger('ultimo_mensaje_contact_id')->nullable()->after('ultimo_mensaje_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['ultimo_mensaje_id', 'ultimo_mensaje_contact_id']);
        });
    }
};
