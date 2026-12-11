<?php

namespace App\Support\Settings;

use Illuminate\Support\Facades\File;
use RuntimeException;

final class SystemSeedCatalog
{
    /** @return array{schema_version: int, version: string, source: string, default: string, locales: array<string, string>} */
    public static function languages(): array
    {
        $dataset = json_decode(File::get(database_path('data/system/locales.json')), true, flags: JSON_THROW_ON_ERROR);
        $locales = $dataset['locales'] ?? null;
        $default = $dataset['default'] ?? null;
        if (($dataset['schema_version'] ?? null) !== 1 || ! is_string($dataset['version'] ?? null) || ! is_string($dataset['source'] ?? null)
            || ! is_array($locales) || ! is_string($default) || ! isset($locales[$default])) {
            throw new RuntimeException('Invalid system language dataset.');
        }

        foreach ($locales as $code => $name) {
            if (! is_string($code) || ! preg_match('/^[a-z]{2}$/D', $code) || ! is_string($name) || trim($name) === '' || mb_strlen($name) > 80) {
                throw new RuntimeException('Invalid system language entry.');
            }
        }

        return $dataset;
    }

    /** @return array<string, array<string, array{name: string, labels: array<string, string>}>> */
    public static function references(): array
    {
        return require database_path('data/localization/search-filter-labels.php');
    }
}
