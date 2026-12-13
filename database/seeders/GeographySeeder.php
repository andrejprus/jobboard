<?php

namespace Database\Seeders;

use App\Actions\Geography\ImportGeographyAction;
use App\Services\Geography\ImportGeographyDataset;
use Illuminate\Database\Seeder;

class GeographySeeder extends Seeder
{
    public function run(ImportGeographyAction $import, bool $missingOnly = false): void
    {
        $import->run(seed: function (ImportGeographyDataset $dataset): void {
            $this->callWith(CountriesSeeder::class, ['dataset' => $dataset]);
            $this->callWith(RegionsSeeder::class, ['dataset' => $dataset]);
            $this->callWith(CitiesSeeder::class, ['dataset' => $dataset]);
        }, missingOnly: $missingOnly);

        // A full region import merges labels itself. The system seed skips existing rows.
        if ($missingOnly) {
            $this->call(RegionLabelsSeeder::class);
        }
    }
}
