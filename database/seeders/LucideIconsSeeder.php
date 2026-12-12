<?php

namespace Database\Seeders;

use App\Actions\Icons\SyncLucideIcons;
use Illuminate\Database\Seeder;

final class LucideIconsSeeder extends Seeder
{
    public function run(SyncLucideIcons $sync): void
    {
        $sync(preserveSettings: true);
    }
}
