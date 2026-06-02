<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('context_fb_message_id', 255)->nullable()->after('channel_message_id');
            $table->index('context_fb_message_id', 'messages_context_fb_msgid_idx');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('messages_context_fb_msgid_idx');
            $table->dropColumn('context_fb_message_id');
        });
    }
};
