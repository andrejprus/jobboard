<?php

namespace Database\Seeders;

use App\Actions\Geography\ImportGeographyAction;
use Illuminate\Database\Seeder;

class CountriesSeeder extends Seeder
{
    public function run(ImportGeographyAction $import, mixed $dataset = null): void
    {
        if ($dataset === null) {
            $import->run(seed: $import->countries(...));

            return;
        }

        $import->countries($dataset);
    }
}
