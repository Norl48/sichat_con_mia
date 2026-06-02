<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tablas del motor FlowMaker (creadas con migracion Laravel): se puede
        // usar FK con nullOnDelete sin romper convenciones.
        Schema::table('flows', function (Blueprint $t) {
            $t->foreignId('bot_phone_id')->nullable()->after('purpose')
                ->constrained('bot_phone_numbers')->nullOnDelete();
            $t->index('bot_phone_id');
        });

        Schema::table('flow_triggers', function (Blueprint $t) {
            $t->foreignId('bot_phone_id')->nullable()->after('priority')
                ->constrained('bot_phone_numbers')->nullOnDelete();
            $t->index('bot_phone_id');
        });

        Schema::table('flow_executions', function (Blueprint $t) {
            $t->foreignId('bot_phone_id')->nullable()->after('channel')
                ->constrained('bot_phone_numbers')->nullOnDelete();
            $t->index('bot_phone_id');
        });

        // `messages` es tabla legacy sin migracion create (esquema externo).
        // Convencion del repo para estas tablas: columna nullable sin FK +
        // indice nombrado (igual que add_sent_by_user_id_to_messages_table).
        Schema::table('messages', function (Blueprint $t) {
            $t->unsignedBigInteger('bot_phone_id')->nullable()->after('channel');
            $t->index('bot_phone_id', 'messages_bot_phone_id_idx');
        });
    }

    public function down(): void
    {
        foreach (['flows', 'flow_triggers', 'flow_executions'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropForeign(['bot_phone_id']);
                $t->dropColumn('bot_phone_id');
            });
        }

        Schema::table('messages', function (Blueprint $t) {
            $t->dropIndex('messages_bot_phone_id_idx');
            $t->dropColumn('bot_phone_id');
        });
    }
};
