<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_listings', fn (Blueprint $table) => $table->json('screening_questions')->nullable());
        Schema::table('applications', fn (Blueprint $table) => $table->json('screening_answers')->nullable());
    }

    public function down(): void
    {
        Schema::table('applications', fn (Blueprint $table) => $table->dropColumn('screening_answers'));
        Schema::table('job_listings', fn (Blueprint $table) => $table->dropColumn('screening_questions'));
    }
};
