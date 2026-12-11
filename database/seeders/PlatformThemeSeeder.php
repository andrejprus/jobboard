<?php

namespace Database\Seeders;

use App\Actions\Settings\Theme\InstallLightTheme;
use Illuminate\Database\Seeder;

final class PlatformThemeSeeder extends Seeder
{
    public function run(InstallLightTheme $theme): void
    {
        $theme->handle();
    }
}
