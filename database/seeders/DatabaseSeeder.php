<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(SystemSeeder::class);
        $this->callWith(ProfessionalTaxonomySeeder::class, ['includeLpk' => false]);
        $this->call(PublicPoliciesSeeder::class);
    }
}
