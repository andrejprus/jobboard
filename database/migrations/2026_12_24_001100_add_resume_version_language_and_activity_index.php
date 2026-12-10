<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resume_versions', function (Blueprint $table): void {
            $table->string('language', 42)->nullable();
        });
        Schema::table('candidate_activity_events', function (Blueprint $table): void {
            $table->index(['user_id', 'subject_id', 'id'], 'candidate_activity_resume_history');
        });
    }

    public function down(): void
    {
        Schema::table('candidate_activity_events', function (Blueprint $table): void {
            $table->dropIndex('candidate_activity_resume_history');
        });
        Schema::table('resume_versions', function (Blueprint $table): void {
            $table->dropColumn('language');
        });
    }
};
