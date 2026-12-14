<?php

use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Jobs\UztVacancy;
use App\Support\Settings\SystemSeedCatalog;
use Database\Seeders\SystemReferencesSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([new PartnerVacancy, new UztVacancy] as $model) {
            if (! Schema::hasColumn($model->getTable(), 'facts')) {
                Schema::table($model->getTable(), static fn (Blueprint $table) => $table->json('facts')->nullable());
            }
        }

        // Existing installations keep every edited or disabled reference. New ones use the standard system seeder.
        if (ReferenceEntry::query()->where('kind', 'languages')->exists()) {
            app(SystemReferencesSeeder::class)->installMissing(SystemSeedCatalog::vacancyReferences());
        }
    }

    public function down(): void
    {
        foreach ([new PartnerVacancy, new UztVacancy] as $model) {
            Schema::table($model->getTable(), static fn (Blueprint $table) => $table->dropColumn('facts'));
        }
    }
};
