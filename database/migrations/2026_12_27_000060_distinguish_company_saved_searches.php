<?php

use App\Models\SavedSearches\SavedSearch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table((new SavedSearch)->getTable(), static function (Blueprint $table): void {
            $table->string('search_kind', 20)->default('jobs');
            $table->index(['user_id', 'search_kind', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table((new SavedSearch)->getTable(), static function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'search_kind', 'id']);
            $table->dropColumn('search_kind');
        });
    }
};
