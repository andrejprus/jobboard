<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cabinet_notifications', function (Blueprint $table): void {
            $table->string('delivery_key', 160)->nullable();
            $table->unique(['user_id', 'delivery_key'], 'cabinet_notifications_delivery');
        });
    }

    public function down(): void
    {
        Schema::table('cabinet_notifications', function (Blueprint $table): void {
            $table->dropUnique('cabinet_notifications_delivery');
            $table->dropColumn('delivery_key');
        });
    }
};
