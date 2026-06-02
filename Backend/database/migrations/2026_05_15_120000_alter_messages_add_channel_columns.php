<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('channel', 20)->default('whatsapp')->after('id')->index();
            $table->string('channel_message_id', 120)->nullable()->after('fb_message_id');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE messages MODIFY fb_message_id VARCHAR(255) NULL');
        } else {
            Schema::table('messages', function (Blueprint $table) {
                $table->string('fb_message_id', 255)->nullable()->change();
            });
        }

        DB::table('messages')->update([
            'channel' => 'whatsapp',
            'channel_message_id' => DB::raw('fb_message_id'),
        ]);

        Schema::table('messages', function (Blueprint $table) {
            $table->index(['channel', 'channel_message_id'], 'messages_channel_msgid_idx');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('messages_channel_msgid_idx');
            $table->dropIndex(['channel']);
            $table->dropColumn(['channel', 'channel_message_id']);
        });
    }
};
