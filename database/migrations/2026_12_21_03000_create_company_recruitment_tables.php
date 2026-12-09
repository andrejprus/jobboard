<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->string('position')->nullable();
            $table->json('permissions');
            $table->boolean('active')->default(true);
            $table->timestamp('joined_at');
            $table->timestamps();
            $table->unique(['company_id', 'user_id']);
            $table->index(['user_id', 'active']);
        });

        Schema::create('company_member_jobs', function (Blueprint $table) {
            $table->foreignId('company_member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_id')->constrained('job_listings')->cascadeOnDelete();
            $table->primary(['company_member_id', 'job_id']);
        });

        Schema::create('company_profiles', function (Blueprint $table) {
            $table->foreignId('company_id')->primary()->constrained()->cascadeOnDelete();

            foreach (['legal_name', 'registration_number', 'vat_number', 'country', 'legal_address', 'office_address',
                'industry', 'size', 'phone', 'email', 'cover_url'] as $field) {
                $table->string($field)->nullable();
            }

            $table->unsignedSmallInteger('founded_year')->nullable();
            $table->unsignedInteger('employee_count')->nullable();
            $table->json('social_links')->nullable();
            $table->json('office_photos')->nullable();

            foreach (['history', 'mission', 'culture', 'work_conditions', 'benefits', 'development', 'hiring_process'] as $field) {
                $table->text($field)->nullable();
            }

            $table->timestamps();
        });

        Schema::create('recruitment_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->string('name');
            $table->string('public_status')->nullable();
            $table->unsignedSmallInteger('position');
            $table->unique(['company_id', 'key']);
        });

        Schema::create('recruitment_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('stage_key');
            $table->string('public_status');
            $table->text('closing_reason')->nullable();
            $table->timestamp('stage_changed_at');
            $table->timestamps();
            $table->index(['company_id', 'stage_key']);
        });

        Schema::create('recruitment_stage_transitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_stage');
            $table->string('to_stage');
            $table->string('public_status')->nullable();
            $table->timestamp('created_at');
            $table->index(['company_id', 'public_status', 'created_at'], 'recruitment_stage_metrics');
            $table->index(['application_id', 'created_at']);
        });

        Schema::create('recruitment_job_details', function (Blueprint $table) {
            $table->foreignId('job_id')->primary()->constrained('job_listings')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority')->default('normal');
            $table->unsignedSmallInteger('openings')->default(1);
            $table->timestamps();
        });

        Schema::create('recruitment_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at');
        });

        Schema::create('recruitment_interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organizer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('proposed_at')->nullable();
            $table->string('timezone');
            $table->string('format');
            $table->string('location')->nullable();
            $table->string('contact')->nullable();
            $table->text('instructions')->nullable();
            $table->string('status')->default('invited');
            $table->timestamps();
            $table->index(['company_id', 'starts_at']);
            $table->index(['organizer_id', 'starts_at']);
        });

        Schema::create('recruitment_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_id')->nullable()->constrained('job_listings')->cascadeOnDelete();
            $table->foreignId('application_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('priority');
            $table->string('status');
            $table->timestamp('due_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'due_at']);
        });

        Schema::create('recruitment_talent_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('category')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('recruitment_talent_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('list_id')->constrained('recruitment_talent_lists')->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->json('tags')->nullable();
            $table->text('note')->nullable();
            $table->string('processing_basis');
            $table->timestamp('remind_at')->nullable();
            $table->timestamp('retain_until');
            $table->timestamps();
            $table->unique(['list_id', 'application_id']);
        });

        Schema::create('recruitment_scorecard_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->json('criteria');
            $table->timestamps();
        });

        Schema::create('recruitment_scorecards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->constrained('recruitment_scorecard_templates')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('ratings');
            $table->timestamps();
            $table->unique(['application_id', 'template_id', 'author_id'], 'recruitment_scorecard_author');
        });

        Schema::create('recruitment_notification_reads', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('notification_key');
            $table->timestamp('read_at');
            $table->primary(['user_id', 'company_id', 'notification_key'], 'recruitment_notifications_read_pk');
        });

        Schema::create('recruitment_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->json('details')->nullable();
            $table->timestamp('created_at');
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach ([
            'recruitment_activities', 'recruitment_notification_reads', 'recruitment_scorecards', 'recruitment_scorecard_templates',
            'recruitment_talent_entries', 'recruitment_talent_lists', 'recruitment_tasks',
            'recruitment_interviews', 'recruitment_notes', 'recruitment_job_details',
            'recruitment_stage_transitions', 'recruitment_cases', 'recruitment_stages',
            'company_profiles', 'company_member_jobs', 'company_members',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
