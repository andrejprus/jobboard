<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidate_profile_entries', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->nullable();
            $table->string('unique_key', 100)->nullable();
            $table->unique(['user_id', 'type', 'unique_key'], 'career_entry_identity');
            $table->index(['user_id', 'type', 'sort_order'], 'career_entry_order');
        });
    }

    public function down(): void
    {
        Schema::table('candidate_profile_entries', function (Blueprint $table) {
            $table->dropUnique('career_entry_identity');
            $table->dropIndex('career_entry_order');
            $table->dropColumn(['sort_order', 'unique_key']);
        });
    }
};
