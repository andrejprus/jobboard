<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Historical CLI name still used by older maintenance scripts. */
final class TablerIconsSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(LucideIconsSeeder::class);
    }
}
