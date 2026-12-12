<?php

use App\Actions\CandidateProfiles\IndexProfileOccupations;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_occupation_references', static function (Blueprint $table): void {
            $table->foreignId('profile_id')->constrained('candidate_profiles')->cascadeOnDelete();
            $table->foreignId('reference_id')->constrained('reference_entries')->cascadeOnDelete();
            $table->primary(['profile_id','reference_id']);
            $table->index(['reference_id','profile_id']);
        });
        app(IndexProfileOccupations::class)->rebuild();
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_occupation_references');
    }
};
