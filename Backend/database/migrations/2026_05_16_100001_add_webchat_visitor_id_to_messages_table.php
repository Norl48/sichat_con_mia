<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('webchat_visitor_id')
                ->nullable()
                ->after('contact_id')
                ->constrained('webchat_visitors')
                ->nullOnDelete();
            $table->index(['channel', 'webchat_visitor_id'], 'messages_channel_webchat_visitor_idx');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('messages_channel_webchat_visitor_idx');
            $table->dropConstrainedForeignId('webchat_visitor_id');
        });
    }
};
