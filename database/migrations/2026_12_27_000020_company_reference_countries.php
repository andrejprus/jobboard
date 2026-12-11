<?php

use App\Models\Geography\Country;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(new ReferenceEntry()->getTable(), function (Blueprint $table): void {
            // The catalog is referenced by legacy SQLite triggers, so adding this column must not rebuild its table.
            $table->foreignIdFor(Country::class)->nullable();
            $table->index(['kind', 'country_id', 'active']);
        });
    }

    public function down(): void
    {
        Schema::table(new ReferenceEntry()->getTable(), function (Blueprint $table): void {
            $table->dropIndex(['kind', 'country_id', 'active']);
            $table->dropColumn('country_id');
        });
    }
};
