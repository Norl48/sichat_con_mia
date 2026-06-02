<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->unsignedBigInteger('sent_by_user_id')->nullable()->after('is_message_by_contact');
            $table->index('sent_by_user_id', 'messages_sent_by_user_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('messages_sent_by_user_id_idx');
            $table->dropColumn('sent_by_user_id');
        });
    }
};
