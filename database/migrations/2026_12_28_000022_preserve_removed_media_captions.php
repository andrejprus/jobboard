<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_assets', static function (Blueprint $table): void {
            $table->json('excluded_alt_locales')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media_assets', static function (Blueprint $table): void {
            $table->dropColumn('excluded_alt_locales');
        });
    }
};
