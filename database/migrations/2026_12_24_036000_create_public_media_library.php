<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('path')->unique();
            $table->string('name');
            $table->string('mime', 64);
            $table->unsignedInteger('size_bytes');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->char('sha256', 64)->unique();
            $table->string('source', 120);
            $table->string('license', 120);
            $table->string('license_url')->nullable();
            $table->string('source_url')->nullable();
            $table->string('attribution')->nullable();
            $table->json('alt_text')->nullable();
            $table->boolean('synthetic')->default(false);
            $table->timestamps();
        });

        Schema::create('media_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_asset_id')->constrained()->restrictOnDelete();
            $table->morphs('attachable');
            $table->string('slot', 40);
            $table->unique(['attachable_type', 'attachable_id', 'slot'], 'media_attachments_unique_slot');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_attachments');
        Schema::dropIfExists('media_assets');
    }
};
