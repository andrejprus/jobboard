<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', fn (Blueprint $table) => $table->unique(['job_id', 'user_id']));
        Schema::table('job_listings', fn (Blueprint $table) => $table->timestamp('paused_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('job_listings', fn (Blueprint $table) => $table->dropColumn('paused_at'));
        Schema::table('applications', fn (Blueprint $table) => $table->dropUnique(['job_id', 'user_id']));
    }
};
