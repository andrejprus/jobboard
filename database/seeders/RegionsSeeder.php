<?php

namespace Database\Seeders;

use App\Support\Geography\ImportGeographyAction;
use Illuminate\Database\Seeder;

class RegionsSeeder extends Seeder
{
    public function run(ImportGeographyAction $import, mixed $dataset = null): void
    {
        if ($dataset === null) {
            $import->run(seed: $import->regions(...));

            return;
        }

        $import->regions($dataset);
    }
}
