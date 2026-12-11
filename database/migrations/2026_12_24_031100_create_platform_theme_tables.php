<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('themes', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->unsignedBigInteger('revision')->default(1);
            $table->json('draft_tokens');
            $table->timestamps();
        });

        Schema::create('theme_publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('theme_id')->constrained()->restrictOnDelete();
            $table->foreignId('publisher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('restored_from_id')->nullable()->constrained('theme_publications');
            $table->json('tokens');
            $table->timestamp('published_at');
            $table->index(['theme_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('theme_publications');
        Schema::dropIfExists('themes');
    }
};
