<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

final class IconRegistrySeeder extends Seeder
{
    public function run(): void
    {
        $this->call(TablerIconsSeeder::class);
    }
}
