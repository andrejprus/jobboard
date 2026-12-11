<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('indexing_requests', function (Blueprint $table): void {
            $table->id();
            // Job and URL history must survive deletion of the vacancy.
            $table->unsignedBigInteger('job_id');
            $table->string('slug');
            $table->string('url', 2048);
            $table->string('type', 16);
            $table->char('fingerprint', 64)->nullable();
            $table->string('status', 16);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('review_at')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->uuid('lease_token')->nullable();
            $table->unsignedSmallInteger('last_http_status')->nullable();
            $table->string('error_code', 40)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['url', 'id']);
            $table->index(['status', 'available_at', 'id']);
            $table->index(['status', 'lease_until']);
            $table->index(['error_code', 'available_at']);
            $table->index(['review_at', 'id']);
        });

        Schema::create('indexing_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('indexing_request_id')->constrained('indexing_requests')->cascadeOnDelete();
            $table->timestamp('claimed_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indexing_attempts');
        Schema::dropIfExists('indexing_requests');
    }
};
