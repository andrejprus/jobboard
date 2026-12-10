<?php

use App\Enums\Notifications\NotificationCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cabinet_notifications', function (Blueprint $table): void {
            $table->string('category', 24)->default(NotificationCategory::System->value);
            $table->unsignedBigInteger('related_id')->nullable();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['user_id', 'category', 'id'], 'cabinet_notifications_category');
        });
    }

    public function down(): void
    {
        Schema::table('cabinet_notifications', function (Blueprint $table): void {
            $table->dropIndex('cabinet_notifications_category');
            $table->dropForeign(['company_id']);
            $table->dropColumn(['category', 'related_id', 'company_id']);
        });
    }
};
