<?php

namespace Database\Seeders;

use App\Models\Settings\PlatformSetting;
use App\Support\Settings\PlatformUiSettings;
use Illuminate\Database\Seeder;

final class PlatformUiSettingsSeeder extends Seeder
{
    public function run(): void
    {
        PlatformSetting::installDefaults(PlatformUiSettings::values());
    }
}
