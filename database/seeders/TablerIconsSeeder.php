<?php

namespace Database\Seeders;

use App\Actions\Icons\SyncTablerIcons;
use Illuminate\Database\Seeder;

final class TablerIconsSeeder extends Seeder
{
    public function run(SyncTablerIcons $sync): void
    {
        $sync(preserveSettings: true);
    }
}
