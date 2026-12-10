<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translation_glossary', function (Blueprint $table): void {
            $table->id();
            $table->string('source_locale', 42);
            $table->string('target_locale', 42);
            $table->foreign('source_locale')->references('code')->on('managed_languages')->restrictOnDelete();
            $table->foreign('target_locale')->references('code')->on('managed_languages')->restrictOnDelete();
            $table->string('source_term', 200);
            $table->string('source_normalized', 200);
            $table->string('preferred_translation', 200);
            $table->string('preferred_normalized', 200);
            $table->string('context', 160)->default('');
            $table->string('context_normalized', 160)->default('');
            $table->text('notes')->nullable();
            $table->json('alternatives');
            $table->json('forbidden');
            $table->boolean('is_required')->default(false);
            $table->timestamps();
            $table->unique(['target_locale', 'source_locale', 'source_normalized', 'context_normalized'], 'translation_glossary_term_unique');
            $table->index(['target_locale', 'source_normalized'], 'translation_glossary_target_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_glossary');
    }
};
