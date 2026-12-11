<?php

namespace Database\Seeders;

use App\Models\Seo\SeoSetting;
use App\Services\Seo\SeoConfiguration;
use Illuminate\Database\Seeder;

final class SeoSettingsSeeder extends Seeder
{
    public function run(): void
    {
        SeoSetting::query()->firstOrCreate(['locale' => config('app.locale', 'en')], [
            'data' => array_fill_keys(SeoConfiguration::SETTINGS_FLAGS, true),
        ]);
    }
}
