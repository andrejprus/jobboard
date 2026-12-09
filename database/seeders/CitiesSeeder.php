<?php

namespace Database\Seeders;

use App\Actions\Geography\ImportGeographyAction;
use Illuminate\Database\Seeder;

class CitiesSeeder extends Seeder
{
    public function run(ImportGeographyAction $import, mixed $dataset = null): void
    {
        if ($dataset === null) {
            $import->run(seed: $import->cities(...));

            return;
        }

        $import->cities($dataset);
    }
}
