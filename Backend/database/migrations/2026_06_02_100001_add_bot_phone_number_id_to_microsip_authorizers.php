<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('microsip_authorizers', function (Blueprint $table) {
            $table->unsignedBigInteger('bot_phone_number_id')
                ->nullable()
                ->after('plantilla_whatsapp')
                ->comment('Número de WhatsApp desde el que se notifica a este autorizador. Null = usar el número principal del sistema.');

            $table->foreign('bot_phone_number_id')
                ->references('id')
                ->on('bot_phone_numbers')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('microsip_authorizers', function (Blueprint $table) {
            $table->dropForeign(['bot_phone_number_id']);
            $table->dropColumn('bot_phone_number_id');
        });
    }
};
