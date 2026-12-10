<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidate_favorites', fn (Blueprint $table) => $table->index('job_id', 'candidate_favorites_job'));
    }

    public function down(): void
    {
        Schema::table('candidate_favorites', fn (Blueprint $table) => $table->dropIndex('candidate_favorites_job'));
    }
};
