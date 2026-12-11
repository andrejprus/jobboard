<?php

namespace Database\Seeders;

use App\Enums\Localization\LocaleDirection;
use App\Models\Localization\ManagedLocale;
use App\Support\Settings\SystemSeedCatalog;
use Illuminate\Database\Seeder;

final class SystemLanguagesSeeder extends Seeder
{
    public function run(): void
    {
        ['locales' => $locales, 'default' => $default] = SystemSeedCatalog::languages();
        $hasDefault = ManagedLocale::query()->where('is_default', true)->exists();
        $now = now();
        $rows = [];
        foreach ($locales as $code => $name) {
            $rows[] = [
                'code' => $code, 'name' => $name, 'native_name' => $name, 'direction' => LocaleDirection::LeftToRight->value,
                'active' => true, 'is_default' => ! $hasDefault && $code === $default,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }

        ManagedLocale::query()->insertOrIgnore($rows);
    }
}
