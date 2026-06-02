<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('respuestas_encuestas', function (Blueprint $t) {
            // Sin FK por consistencia con survey_template_id (Tanda 1) y
            // porque messages es tabla legacy sin migration create.
            $t->unsignedBigInteger('bot_phone_id')->nullable()->after('survey_template_id');
            $t->index(['bot_phone_id', 'survey_template_id'], 'respuestas_bot_template_idx');
        });

        // Backfill desde messages. Matchear contra messages.fb_message_id usando
        // el fb_message_id_encuesta guardado en respuestas_encuestas.
        // WHERE bot_phone_id IS NULL hace el backfill idempotente.
        DB::statement("
            UPDATE respuestas_encuestas r
            INNER JOIN messages m ON m.fb_message_id = r.fb_message_id_encuesta
            SET r.bot_phone_id = m.bot_phone_id
            WHERE r.bot_phone_id IS NULL
              AND m.bot_phone_id IS NOT NULL
        ");
    }

    public function down(): void
    {
        Schema::table('respuestas_encuestas', function (Blueprint $t) {
            $t->dropIndex('respuestas_bot_template_idx');
            $t->dropColumn('bot_phone_id');
        });
    }
};
