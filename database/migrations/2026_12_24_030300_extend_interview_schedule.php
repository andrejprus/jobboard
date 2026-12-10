<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recruitment_interviews', function (Blueprint $table): void {
            $table->string('title', 150)->nullable();
            $table->text('description')->nullable();
            $table->text('candidate_message')->nullable();
        });

        Schema::create('recruitment_interview_participants', function (Blueprint $table): void {
            $table->foreignId('interview_id')->constrained('recruitment_interviews')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['interview_id', 'user_id']);
            $table->index(['user_id', 'interview_id']);
        });
        Schema::table('recruitment_activities', fn (Blueprint $table) => $table->index(
            ['company_id', 'subject_type', 'subject_id', 'id'], 'recruitment_activities_subject_history',
        ));
    }

    public function down(): void
    {
        Schema::table('recruitment_activities', fn (Blueprint $table) => $table->dropIndex('recruitment_activities_subject_history'));
        Schema::dropIfExists('recruitment_interview_participants');
        Schema::table('recruitment_interviews', fn (Blueprint $table) => $table->dropColumn(['title', 'description', 'candidate_message']));
    }
};
