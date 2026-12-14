<?php

use App\Models\ContentManagement\ContactMessage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table((new ContactMessage)->getTable(), function (Blueprint $table): void {
            $table->string('mail_locale', 42)->nullable();
            $table->unsignedInteger('mail_attempts')->default(0);
            $table->timestamp('mail_next_attempt_at')->nullable()->index();
            $table->timestamp('mail_delivered_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table((new ContactMessage)->getTable(), function (Blueprint $table): void {
            $table->dropIndex(['mail_next_attempt_at']);
            $table->dropColumn(['mail_locale', 'mail_attempts', 'mail_next_attempt_at', 'mail_delivered_at']);
        });
    }
};
