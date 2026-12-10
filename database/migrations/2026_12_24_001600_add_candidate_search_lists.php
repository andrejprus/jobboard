<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recruitment_candidate_lists', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->timestamps();
            $table->index(['company_id', 'user_id', 'name', 'id'], 'candidate_list_owner_name');
        });

        Schema::create('recruitment_candidate_list_members', function (Blueprint $table): void {
            $table->foreignId('list_id')->constrained('recruitment_candidate_lists')->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained('users')->cascadeOnDelete()->index();
            $table->primary(['list_id', 'candidate_id'], 'candidate_list_member_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recruitment_candidate_list_members');
        Schema::dropIfExists('recruitment_candidate_lists');
    }
};
