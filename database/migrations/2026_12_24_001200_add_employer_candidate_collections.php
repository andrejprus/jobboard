<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resume_alerts', function (Blueprint $table): void {
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['company_id', 'user_id', 'id'], 'resume_alerts_company_user');
        });

        Schema::create('recruitment_saved_candidates', function (Blueprint $table): void {
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->primary(['company_id', 'user_id', 'candidate_id'], 'recruitment_saved_candidates_primary');
            $table->index('candidate_id');
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recruitment_saved_candidates');
        Schema::table('resume_alerts', function (Blueprint $table): void {
            $table->dropIndex('resume_alerts_company_user');
            $table->dropForeign(['company_id']);
            $table->dropColumn('company_id');
        });
    }
};
