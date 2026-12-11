<?php

use App\Enums\Companies\CompanyVerificationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_certifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('certification_type_id')->nullable()->constrained('reference_entries')->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('company_documents')->nullOnDelete();
            $table->string('title', 180);
            $table->string('issuer', 180);
            $table->string('credential_number', 100)->nullable();
            $table->date('issued_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->boolean('does_not_expire')->default(false);
            $table->string('credential_url', 2048)->nullable();
            $table->string('verification_status', 30)->default(CompanyVerificationStatus::Unverified->value);
            $table->text('description')->nullable();
            $table->boolean('is_public')->default(false);
            $table->timestamps();
            $table->index(['company_id', 'is_public', 'id']);
            $table->index(['certification_type_id', 'is_public']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_certifications');
    }
};
