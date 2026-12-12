<?php

use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recruitment_documents', static function (Blueprint $table): void {
            $table->id();
            $table->morphs('subject');
            $table->foreignIdFor(Company::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(JobListing::class, 'job_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Application::class)->nullable()->constrained()->cascadeOnDelete();
            $table->foreignIdFor(User::class, 'candidate_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignIdFor(User::class, 'uploaded_by')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 32);
            $table->string('name', 120);
            $table->string('path')->unique();
            $table->string('mime', 100);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('sample_key', 100)->nullable()->unique();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['subject_type', 'subject_id', 'company_id', 'purpose', 'sha256'], 'recruitment_document_content');
            $table->index(['company_id', 'purpose', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recruitment_documents');
    }
};
