<?php

namespace Database\Seeders;

use App\Actions\Geography\ImportGeographyAction;
use Illuminate\Database\Seeder;

final class RegionLabelsSeeder extends Seeder
{
    public function run(ImportGeographyAction $import): void
    {
        $import->run(seed: $import->regionLabels(...));
    }
}
