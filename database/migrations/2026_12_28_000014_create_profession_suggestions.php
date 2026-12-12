<?php

use App\Enums\JobCategories\ProfessionSuggestionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profession_suggestions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('subcategory_id')->constrained('reference_entries')->restrictOnDelete();
            $table->string('profession_name', 150);
            $table->text('description');
            $table->json('alternative_names');
            $table->json('suggested_skills');
            $table->string('locale', 42);
            $table->text('justification');
            $table->char('submission_hash', 64)->unique();
            $table->json('possible_duplicate_ids');
            $table->enum('status', array_column(ProfessionSuggestionStatus::cases(), 'value'))->default(ProfessionSuggestionStatus::Pending->value);
            $table->foreignId('profession_id')->nullable()->constrained('reference_entries')->restrictOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('review_hash', 64)->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
            $table->index(['company_id', 'author_id']);
            $table->index('author_id');
            $table->index('category_id');
            $table->index('subcategory_id');
            $table->index('profession_id');
            $table->index('reviewer_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profession_suggestions');
    }
};
