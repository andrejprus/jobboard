<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', fn (Blueprint $table) => $table->index(['conversation_id', 'created_at', 'id'], 'chat_legacy_message_timeline'));
        Schema::table('cabinet_notifications', fn (Blueprint $table) => $table->index(['user_id', 'id'], 'cabinet_notifications_inbox'));
        Schema::table('resume_alerts', fn (Blueprint $table) => $table->index(['user_id', 'created_at', 'id'], 'resume_alert_owner_timeline'));
    }

    public function down(): void
    {
        Schema::table('resume_alerts', fn (Blueprint $table) => $table->dropIndex('resume_alert_owner_timeline'));
        Schema::table('cabinet_notifications', fn (Blueprint $table) => $table->dropIndex('cabinet_notifications_inbox'));
        Schema::table('messages', fn (Blueprint $table) => $table->dropIndex('chat_legacy_message_timeline'));
    }
};
