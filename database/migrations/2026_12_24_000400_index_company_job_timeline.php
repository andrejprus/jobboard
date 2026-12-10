<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_listings', static function (Blueprint $table): void {
            $table->index(['company_id', 'created_at', 'id'], 'job_listings_company_timeline');
        });
        Schema::table('candidate_resumes', static function (Blueprint $table): void {
            $table->index(['user_id', 'deleted_at', 'is_primary', 'updated_at', 'id'], 'candidate_resumes_owner_timeline');
        });
    }

    public function down(): void
    {
        Schema::table('job_listings', static function (Blueprint $table): void {
            $table->dropIndex('job_listings_company_timeline');
        });
        Schema::table('candidate_resumes', static function (Blueprint $table): void {
            $table->dropIndex('candidate_resumes_owner_timeline');
        });
    }
};
