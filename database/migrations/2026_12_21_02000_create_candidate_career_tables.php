<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('data');
            $table->timestamps();
        });

        Schema::create('candidate_profile_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->json('data');
            $table->timestamps();
            $table->index(['user_id', 'type', 'id']);
        });

        Schema::create('candidate_resumes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('language', 16);
            $table->string('visibility', 20)->default('private');
            $table->boolean('is_primary')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX candidate_resumes_primary ON candidate_resumes(user_id) WHERE is_primary = 1 AND deleted_at IS NULL');

        Schema::create('resume_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resume_id')->constrained('candidate_resumes')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('path');
            $table->string('original_name');
            $table->string('format', 10);
            $table->unsignedInteger('size_bytes');
            $table->json('content')->nullable();
            $table->string('template', 20)->nullable();
            $table->timestamps();
            $table->unique(['resume_id', 'version']);
        });

        Schema::create('candidate_resume_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resume_version_id')->constrained('resume_versions')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['resume_version_id', 'company_id']);
            $table->index(['company_id', 'id']);
        });

        Schema::table('applications', function (Blueprint $table) {
            $table->foreignId('resume_version_id')->nullable()->constrained('resume_versions')->nullOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
        });

        Schema::create('candidate_favorites', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_id')->constrained('job_listings')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->primary(['user_id', 'job_id']);
        });

        Schema::create('candidate_saved_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100);
            $table->json('filters');
            $table->timestamps();
            $table->index(['user_id', 'id']);
        });

        Schema::create('candidate_activity_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 40);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->timestamp('created_at');
            $table->index(['user_id', 'kind', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_activity_events');
        Schema::dropIfExists('candidate_saved_searches');
        Schema::dropIfExists('candidate_favorites');

        Schema::table('applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resume_version_id');
            $table->dropColumn('withdrawn_at');
        });

        Schema::dropIfExists('candidate_resume_grants');
        Schema::dropIfExists('resume_versions');
        Schema::dropIfExists('candidate_resumes');
        Schema::dropIfExists('candidate_profile_entries');
        Schema::dropIfExists('candidate_profiles');
    }
};
