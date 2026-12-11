<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avatar_assets', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 32);
            $table->string('key', 128);
            $table->string('name');
            $table->string('path')->unique();
            $table->string('sha256', 64)->unique();
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->string('mime', 40);
            $table->boolean('assignable')->default(false);
            $table->timestamps();
            $table->unique(['source', 'key']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_demo')->default(false);
            $table->unsignedBigInteger('avatar_asset_id')->nullable()->index();
            $table->timestamp('avatar_managed_at')->nullable();
            $table->index(['is_demo', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['is_demo', 'id']);
            $table->dropIndex(['avatar_asset_id']);
            $table->dropColumn(['is_demo', 'avatar_asset_id', 'avatar_managed_at']);
        });

        Schema::dropIfExists('avatar_assets');
    }
};
