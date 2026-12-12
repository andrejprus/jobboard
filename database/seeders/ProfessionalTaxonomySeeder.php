<?php

namespace Database\Seeders;

use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class ProfessionalTaxonomySeeder extends Seeder
{
    public function run(bool $includeLpk = true): void
    {
        DB::transaction(function () use ($includeLpk): void {
            if ($includeLpk) {
                $this->call(SystemReferencesSeeder::class);
                $this->call(LpkCatalogSeeder::class);
            }
            $this->call(OccupationCatalogSeeder::class);
            $this->call(JobPreferenceWeightsSeeder::class);
            ReferenceCatalog::initializeCategoryIcons();
        }, attempts: 3);
        $this->call($includeLpk ? SystemImagesSeeder::class : CategoryImagesSeeder::class);
    }
}
