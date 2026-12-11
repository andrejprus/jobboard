<?php

namespace Database\Seeders;

use App\Models\Settings\PlatformSetting;
use Illuminate\Database\Seeder;

final class SystemSettingsSeeder extends Seeder
{
    public function run(): void
    {
        PlatformSetting::installDefaults(PlatformSetting::defaults());
    }
}
