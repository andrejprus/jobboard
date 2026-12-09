<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->timestamp('published_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('country', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('currency', 3)->nullable();
            $table->unsignedBigInteger('views_count')->default(0);
        });

        Schema::create('company_admin_reviews', function (Blueprint $table) {
            $table->foreignId('company_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('status', 30);
            $table->boolean('publishing_restricted')->default(false);
            $table->string('note', 1000)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('company_verification_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('path')->unique();
            $table->string('mime_type', 80);
            $table->unsignedBigInteger('size_bytes');
            $table->timestamp('created_at');
            $table->index(['company_id', 'created_at']);
        });

        Schema::create('candidate_profile_reviews', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('hidden')->default(false);
            $table->string('note', 1000)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('report_assignments', function (Blueprint $table) {
            $table->foreignId('report_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority', 12)->default('normal');
            $table->timestamps();
        });

        Schema::create('candidate_privacy_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('status', 12)->default('pending');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution_note', 1000)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        DB::statement("CREATE UNIQUE INDEX one_pending_privacy_request ON candidate_privacy_requests (user_id, kind) WHERE status = 'pending'");

        Schema::create('cabinet_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('message');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'read_at']);
        });

        Schema::create('reference_entries', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 32);
            $table->string('code', 80);
            $table->unsignedBigInteger('native_id')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('reference_entries')->restrictOnDelete();
            $table->string('name');
            $table->json('labels')->default('{}');
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['kind', 'code']);
            $table->unique(['kind', 'native_id']);
        });

        $initialReferences = [
            'language_levels' => ['a1' => 'A1', 'a2' => 'A2', 'b1' => 'B1', 'b2' => 'B2', 'c1' => 'C1', 'c2' => 'C2', 'native' => 'Native'],
            'work_formats' => ['onsite' => 'On-site', 'hybrid' => 'Hybrid', 'remote' => 'Remote'],
            'currencies' => ['EUR' => 'Euro', 'USD' => 'US dollar', 'GBP' => 'Pound sterling'],
            'languages' => ['en' => 'English', 'lt' => 'Lithuanian', 'lv' => 'Latvian', 'et' => 'Estonian'],
            'countries' => ['LT' => 'Lithuania', 'LV' => 'Latvia', 'EE' => 'Estonia'],
            'application_statuses' => [
                'submitted' => 'Submitted', 'viewed' => 'Viewed', 'under_review' => 'Under review',
                'interview' => 'Interview', 'offer' => 'Offer', 'hired' => 'Hired', 'rejected' => 'Rejected',
                'withdrawn' => 'Withdrawn', 'job_closed' => 'Job closed',
            ],
        ];

        foreach ($initialReferences as $kind => $references) {
            $order = 0;
            foreach ($references as $code => $name) {
                DB::table('reference_entries')->insert([
                    'kind' => $kind, 'code' => mb_strtolower($code), 'name' => $name, 'sort_order' => $order++,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        Schema::create('managed_languages', function (Blueprint $table) {
            $table->string('code', 12)->primary();
            $table->string('name', 80);
            $table->boolean('active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX one_default_language ON managed_languages (is_default) WHERE is_default = 1');
        DB::table('managed_languages')->insert([
            'code' => 'en', 'name' => 'English', 'active' => true, 'is_default' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::create('translation_versions', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 12);
            $table->foreign('locale')->references('code')->on('managed_languages')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->json('entries');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->unique(['locale', 'version']);
        });

        Schema::create('platform_content', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80);
            $table->string('locale', 12);
            $table->foreign('locale')->references('code')->on('managed_languages')->restrictOnDelete();
            $table->string('title', 150);
            $table->text('body');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['slug', 'locale']);
        });

        Schema::create('api_request_metrics', function (Blueprint $table) {
            $table->id();
            $table->timestamp('hour');
            $table->string('route', 200);
            $table->unsignedSmallInteger('status');
            $table->unsignedBigInteger('requests')->default(0);
            $table->unsignedBigInteger('duration_ms')->default(0);
            $table->unsignedBigInteger('sql_ms')->default(0);
            $table->unsignedBigInteger('slow_queries')->default(0);
            $table->unique(['hour', 'route', 'status']);
        });
    }

    public function down(): void
    {
        foreach ([
            'api_request_metrics', 'platform_content', 'translation_versions', 'managed_languages',
            'reference_entries', 'cabinet_notifications', 'candidate_privacy_requests', 'report_assignments',
            'candidate_profile_reviews', 'company_verification_documents', 'company_admin_reviews',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropColumn(['published_at', 'closed_at', 'archived_at', 'expires_at', 'country', 'city', 'currency', 'views_count']);
        });
    }
};
