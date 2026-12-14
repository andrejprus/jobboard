<?php

namespace App\Support\Settings;

use App\Services\Localization\ManagedLanguage;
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
            if (! is_string($code) || strlen($code) > ManagedLanguage::MAX_CODE_LENGTH || ! preg_match('/\A'.ManagedLanguage::CODE.'\z/', $code) || ! is_string($name) || trim($name) === '' || mb_strlen($name) > 80) {
                throw new RuntimeException('Invalid system language entry.');
            }
        }

        return $dataset;
    }

    /** @return array<string, array<string, array{name: string, labels: array<string, string>}>> */
    public static function references(): array
    {
        return array_replace_recursive(
            require database_path('data/localization/search-filter-labels.php'),
            self::vacancyReferences(),
        );
    }

    /** @return array<string, array<string, array{name: string, labels: array<string, string>}>> */
    public static function vacancyReferences(): array
    {
        return require database_path('data/localization/vacancy-filter-labels.php');
    }

    /** @return array<string,array<string,string>> */
    public static function legacyCategoryLabels(): array
    {
        $known = self::references()['categories'];
        $translations = file(database_path('data/occupations/jobboard-root-labels.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (! $translations) {
            throw new RuntimeException('JobBoard occupation branches are missing.');
        }
        $columns = explode('|', array_shift($translations));
        array_shift($columns);
        $labels = [];
        foreach ($translations as $translation) {
            $localized = explode('|', $translation);
            $code = array_shift($localized);
            $labels[$code] = [...array_combine($columns, $localized), ...($known[$code]['labels'] ?? [])];
        }
        foreach ($known as $code => $row) {
            $labels[$code] ??= $row['labels'];
        }

        foreach (File::lines(database_path('data/occupations/jobboard-branches.txt'))->filter() as $line) {
            [$code,$name] = explode('|', $line, 3);
            $labels[$code]['en'] = $name;
        }
        foreach ($known as $code => $row) {
            $labels[$code]['en'] = $row['name'];
        }

        return $labels;
    }
}
