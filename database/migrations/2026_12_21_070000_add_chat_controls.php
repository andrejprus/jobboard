<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->boolean('company_bound')->default(false);
            $table->index(['employer_id', 'updated_at'], 'chat_employer_inbox');
            $table->index(['seeker_id', 'updated_at'], 'chat_candidate_inbox');
        });
        DB::table('conversations')->whereNotNull('company_id')->orWhereNotNull('job_listing_id')->update(['company_bound' => true]);

        Schema::table('messages', function (Blueprint $table): void {
            $table->string('client_nonce', 64)->nullable();
            $table->string('client_digest', 64)->nullable();
            $table->unique(['conversation_id', 'sender_id', 'client_nonce'], 'chat_message_nonce');
            $table->index(['conversation_id', 'id'], 'chat_message_history');
            $table->index(['conversation_id', 'read_at'], 'chat_unread_messages');
        });

        Schema::create('message_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->string('name', 200);
            $table->string('mime', 100);
            $table->unsignedInteger('size_bytes');
            $table->unsignedTinyInteger('position');
            $table->string('storage_path')->unique();
            $table->timestamps();
            $table->unique(['message_id', 'position']);
        });

        Schema::create('chat_contact_blocks', function (Blueprint $table): void {
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->primary(['blocker_id', 'blocked_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_contact_blocks');
        Schema::dropIfExists('message_attachments');

        Schema::table('messages', function (Blueprint $table): void {
            $table->dropUnique('chat_message_nonce');
            $table->dropIndex('chat_message_history');
            $table->dropIndex('chat_unread_messages');
            $table->dropColumn(['client_nonce', 'client_digest']);
        });

        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropIndex('chat_employer_inbox');
            $table->dropIndex('chat_candidate_inbox');
            $table->dropColumn('company_bound');
        });
    }
};
