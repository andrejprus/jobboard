<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resume_write_requests', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('key_hash', 64);
            $table->char('payload_hash', 64);
            $table->foreignId('resume_id')->constrained('candidate_resumes')->cascadeOnDelete();
            $table->primary(['user_id', 'key_hash']);
            $table->index('resume_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resume_write_requests');
    }
};
