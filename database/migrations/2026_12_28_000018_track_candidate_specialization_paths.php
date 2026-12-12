<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidate_occupation_references', static function (Blueprint $table): void {
            $table->foreignId('specialization_parent_id')->nullable()->constrained('reference_entries')->cascadeOnDelete();
            $table->boolean('independent')->default(true);
            $table->index(['specialization_parent_id', 'reference_id'], 'candidate_specialization_by_profession');
        });
    }

    public function down(): void
    {
        Schema::table('candidate_occupation_references', static function (Blueprint $table): void {
            $table->dropIndex('candidate_specialization_by_profession');
            $table->dropForeign(['specialization_parent_id']);
            $table->dropColumn(['specialization_parent_id', 'independent']);
        });
    }
};
