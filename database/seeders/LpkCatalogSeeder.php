<?php

namespace Database\Seeders;

use App\Actions\CandidateProfiles\IndexProfileOccupations;
use App\Actions\JobCategories\ImportLpkCatalog;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Seeder;

final class LpkCatalogSeeder extends Seeder
{
    public function run(ImportLpkCatalog $import): void
    {
        $report = $import->run(LpkDataset::read(LpkDataset::locales()));
        ReferenceCatalog::initializeCategoryIcons();
        if ($report['added'] > 0) {
            app(IndexProfileOccupations::class)->rebuild();
        }
        if ($report['conflicts']) {
            $this->command?->warn(json_encode($report['conflicts'], JSON_THROW_ON_ERROR));
        }
    }
}
