<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translation_revisions', function (Blueprint $table): void {
            $table->id();
            $table->string('locale', 42);
            $table->foreign('locale')->references('code')->on('managed_languages')->restrictOnDelete();
            $table->string('key', 160);
            $table->unsignedInteger('revision');
            $table->text('text')->nullable();
            $table->text('previous_text')->nullable();
            $table->string('status', 24);
            $table->string('previous_status', 24);
            $table->string('source', 24);
            $table->char('source_hash', 64);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('comment', 2000)->nullable();
            $table->timestamp('created_at');
            $table->timestamp('published_at')->nullable();
            $table->unique(['locale', 'key', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_revisions');
    }
};
