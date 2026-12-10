<?php

namespace App\Services\Localization;

use Illuminate\Support\Arr;
use Illuminate\Translation\FileLoader;

final class VendorTranslationCatalog
{
    public static function allows(string $namespace, string $group): bool
    {
        return in_array($group, config('translation-namespaces', [])[$namespace] ?? [], true);
    }

    /** @return array<string, string> */
    public static function entries(FileLoader $files, string $locale): array
    {
        $entries = [];
        $approved = array_intersect_key(config('translation-namespaces', []), $files->namespaces());
        foreach ($approved as $namespace => $groups) {
            foreach ($groups as $group) {
                foreach (Arr::dot($files->load($locale, $group, $namespace)) as $key => $value) {
                    if (is_string($value) && UiLanguageCatalog::translated($value)) {
                        $entries[$namespace.'::'.$group.'.'.$key] = $value;
                    }
                }
            }
        }

        return $entries;
    }
}
