<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([SystemSeeder::class, OccupationCatalogSeeder::class]);
        $this->call(PublicPoliciesSeeder::class);
    }
}
