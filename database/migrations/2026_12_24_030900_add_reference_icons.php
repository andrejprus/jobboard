<?php

use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reference_entries', function (Blueprint $table): void {
            $table->string('icon_code', 120)->nullable();
            $table->string('default_icon_code', 120)->nullable();
        });

        ReferenceCatalog::initializeCategoryIcons();
    }

    public function down(): void
    {
        Schema::table('reference_entries', fn (Blueprint $table) => $table->dropColumn(['icon_code', 'default_icon_code']));
    }
};
