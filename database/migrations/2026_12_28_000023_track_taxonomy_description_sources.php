<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reference_entries', static function (Blueprint $table): void {
            $table->json('description_revisions')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reference_entries', static function (Blueprint $table): void {
            $table->dropColumn('description_revisions');
        });
    }
};
