<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_content_revisions', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 80);
            $table->string('locale', 42);
            $table->foreign('locale')->references('code')->on('managed_languages')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 24);
            $table->string('title', 150);
            $table->text('body');
            $table->text('body_document')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unique(['slug', 'locale', 'version']);
        });

        DB::table('platform_content_revisions')->insertUsing(
            ['slug', 'locale', 'version', 'status', 'title', 'body', 'body_document', 'created_at', 'published_at'],
            DB::table('platform_content')->selectRaw("slug, locale, 1, CASE WHEN published_at IS NULL THEN 'draft' ELSE 'published' END, title, body, body_document, updated_at, published_at"),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_content_revisions');
    }
};
