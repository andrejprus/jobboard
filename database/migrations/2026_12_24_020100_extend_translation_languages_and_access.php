<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('managed_languages', function (Blueprint $table): void {
            $table->string('native_name', 80)->nullable();
            $table->string('direction', 3)->nullable();
            $table->string('fallback_locale', 42)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_required')->default(false);
            $table->timestamp('activated_at')->nullable();
            $table->json('labels')->nullable();
        });

        Schema::create('translator_grants', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->json('locales');
            $table->json('domains');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translator_grants');
        Schema::table('managed_languages', function (Blueprint $table): void {
            $table->dropColumn(['native_name', 'direction', 'fallback_locale', 'sort_order', 'is_required', 'activated_at', 'labels']);
        });
    }
};
