<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('skill_user', function (Blueprint $table): void {
            $table->index(['user_id', 'skill_id'], 'skill_user_candidate_skill');
        });
        Schema::table('job_skill', function (Blueprint $table): void {
            $table->index(['job_listing_id', 'skill_id'], 'job_skill_listing_skill');
        });
        Schema::table('applications', function (Blueprint $table): void {
            $table->index(['user_id', 'job_id'], 'applications_candidate_job');
        });
        Schema::table('job_listings', function (Blueprint $table): void {
            $table->index(['company_id', 'status', 'created_at', 'id'], 'job_listings_company_status_date');
            $table->index(['status', 'moderation_status', 'is_draft', 'created_at', 'id'], 'job_listings_public_listing');
        });
    }

    public function down(): void
    {
        Schema::table('job_listings', function (Blueprint $table): void {
            $table->dropIndex('job_listings_public_listing');
            $table->dropIndex('job_listings_company_status_date');
        });
        Schema::table('applications', fn (Blueprint $table) => $table->dropIndex('applications_candidate_job'));
        Schema::table('job_skill', fn (Blueprint $table) => $table->dropIndex('job_skill_listing_skill'));
        Schema::table('skill_user', fn (Blueprint $table) => $table->dropIndex('skill_user_candidate_skill'));
    }
};
