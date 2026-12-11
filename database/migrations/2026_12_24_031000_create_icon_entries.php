<?php

use App\Models\Icons\IconEntry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(new IconEntry()->getTable(), function (Blueprint $table): void {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('library', 16);
            $table->string('icon_name', 100);
            $table->string('variant', 12);
            $table->string('category', 48);
            $table->json('tags');
            $table->string('label', 100);
            $table->text('description');
            $table->json('aliases');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order');
            $table->string('library_version', 24);
            $table->timestamps();
            $table->unique(['library', 'icon_name', 'variant']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(new IconEntry()->getTable());
    }
};
