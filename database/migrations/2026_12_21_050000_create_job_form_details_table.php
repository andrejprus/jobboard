<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_form_departments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('job_form_details', function (Blueprint $table): void {
            $table->foreignId('job_id')->primary()->constrained('job_listings')->cascadeOnDelete();
            $table->json('data');
            $table->timestamps();
        });

        Schema::create('job_form_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('job_id')->nullable()->constrained('job_listings')->cascadeOnDelete();
            $table->foreignId('copied_from_id')->nullable()->constrained('job_listings')->nullOnDelete();
            $table->foreignId('published_job_id')->nullable()->constrained('job_listings')->nullOnDelete();
            $table->string('client_key', 36)->nullable();
            $table->string('source_fingerprint', 64)->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->string('status', 20)->default('draft');
            $table->json('data');
            $table->timestamps();
            $table->index(['company_id', 'created_by', 'status', 'updated_at'], 'job_form_drafts_owner_listing');
            $table->unique(['company_id', 'created_by', 'client_key'], 'job_form_drafts_client_key');
        });

        DB::statement("CREATE UNIQUE INDEX one_active_job_edit_draft ON job_form_drafts (company_id, created_by, job_id) WHERE status = 'draft' AND job_id IS NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('job_form_drafts');
        Schema::dropIfExists('job_form_details');
        Schema::dropIfExists('job_form_departments');
    }
};
