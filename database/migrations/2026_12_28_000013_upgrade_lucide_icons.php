<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'icon_entries';

    public function up(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->string('label_key', 128)->nullable();
            $table->string('description_key', 128)->nullable();
            $table->index(['library', 'is_active', 'category', 'variant'], 'icons_filter');
        });
    }

    public function down(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropIndex('icons_filter');
            $table->dropColumn(['label_key', 'description_key']);
        });
    }
};
