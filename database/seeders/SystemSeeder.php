<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class SystemSeeder extends Seeder
{
    public function run(bool $includeTaxonomy = true): void
    {
        DB::transaction(function () use ($includeTaxonomy): void {
            $this->call([
                SystemSettingsSeeder::class,
                SystemLanguagesSeeder::class,
                IconRegistrySeeder::class,
                PlatformThemeSeeder::class,
                JobDetailSectionsSeeder::class,
                SeoSettingsSeeder::class,
                SeoTemplatesSeeder::class,
                SystemReferencesSeeder::class,
                LpkCatalogSeeder::class,
            ]);
            $this->callWith(GeographySeeder::class, ['missingOnly' => true]);
            if (! $includeTaxonomy) {
                $this->call(CompanyIndustryClassificationSeeder::class);
            }
            $this->call(CompanyReferencesSeeder::class);
        }, attempts: 5);
        if ($includeTaxonomy) {
            $this->callWith(ProfessionalTaxonomySeeder::class, ['includeLpk' => false]);
        }
        $this->call(SystemImagesSeeder::class);
    }
}
