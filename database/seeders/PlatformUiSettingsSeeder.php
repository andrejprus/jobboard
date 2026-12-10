<?php

namespace Database\Seeders;

use App\Models\Settings\PlatformSetting;
use App\Support\Settings\PlatformUiSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

final class PlatformUiSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $rows = [];
        foreach (PlatformUiSettings::values() as $key => $value) {
            $rows[] = [
                'key' => $key,
                'value' => json_encode($value, JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        PlatformSetting::query()->insertOrIgnore($rows);
        Cache::forget(PlatformSetting::CACHE_KEY);
    }
}
