<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class SystemSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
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
            $this->call([CompanyIndustryClassificationSeeder::class, CompanyReferencesSeeder::class]);
        }, attempts: 5);
        $this->call(SystemImagesSeeder::class);
    }
}
