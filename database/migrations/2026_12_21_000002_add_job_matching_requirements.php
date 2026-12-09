<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table): void {
            $table->json('matching_requirements')->nullable();
            $table->boolean('is_draft')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('job_listings', fn (Blueprint $table) => $table->dropColumn(['matching_requirements', 'is_draft']));
    }
};
