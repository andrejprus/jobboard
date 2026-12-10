<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translation_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->cascadeOnDelete();
            $table->string('locale', 42);
            $table->foreign('locale')->references('code')->on('managed_languages')->restrictOnDelete();
            $table->string('provider', 24);
            $table->string('selection', 24);
            $table->string('status', 24);
            $table->json('items');
            $table->unsignedInteger('estimated_characters');
            $table->unsignedInteger('characters')->default(0);
            $table->unsignedInteger('uncertain_characters')->default(0);
            $table->unsignedInteger('lease_characters')->default(0);
            $table->boolean('truncated')->default(false);
            $table->string('lease_token', 36)->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->timestamps();
            $table->index(['actor_id', 'id']);
            $table->index(['actor_id', 'locale', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_tasks');
    }
};
