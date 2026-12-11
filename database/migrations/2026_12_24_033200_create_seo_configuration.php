<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('locale', 42)->unique();
            $table->json('data');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        Schema::create('seo_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('locale', 42);
            $table->string('type', 32);
            $table->json('data');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['locale', 'type']);
        });

        Schema::create('seo_metadata', function (Blueprint $table): void {
            $table->id();
            $table->string('locale', 42);
            $table->string('path', 500);
            $table->json('data');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['path', 'locale']);
        });

        Schema::create('seo_landing_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('locale', 42);
            $table->string('slug', 120);
            $table->string('title', 120);
            $table->string('summary', 300);
            $table->text('body');
            $table->string('search_path', 500);
            $table->boolean('approved')->default(false);
            $table->boolean('indexable')->default(false);
            $table->boolean('published_indexable')->default(false);
            $table->json('published_data')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['locale', 'slug']);
            $table->index(['published_indexable', 'published_at']);
        });

        Schema::create('seo_redirects', function (Blueprint $table): void {
            $table->id();
            $table->string('source_path', 500)->unique();
            $table->string('target_path', 500);
            $table->unsignedSmallInteger('status');
            $table->boolean('enabled')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->index(['enabled', 'target_path']);
        });

        Schema::create('seo_revisions', function (Blueprint $table): void {
            $table->id();
            $table->string('section', 32);
            $table->unsignedBigInteger('record_id');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('operation', 20);
            $table->json('changes');
            $table->timestamp('created_at');
            $table->index(['section', 'record_id', 'id']);
        });

        Schema::create('seo_audit_results', function (Blueprint $table): void {
            $table->id();
            $table->string('check', 80);
            $table->string('path', 500)->nullable();
            $table->string('status', 20);
            $table->json('context');
            $table->timestamp('checked_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_audit_results');
        Schema::dropIfExists('seo_revisions');
        Schema::dropIfExists('seo_redirects');
        Schema::dropIfExists('seo_landing_pages');
        Schema::dropIfExists('seo_metadata');
        Schema::dropIfExists('seo_templates');
        Schema::dropIfExists('seo_settings');
    }
};
