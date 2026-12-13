<?php

namespace App\Support\Geography;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class GeographyNames
{
    public const CACHE_REVISION = 'geography:revision';

    /** A missing regional translation means the stored endonym, never a UI fallback language. */
    public static function regionLabel(object $region, string $locale): string
    {
        $labels = $region->labels ?? [];
        if (is_string($labels)) {
            $labels = json_decode($labels, true, flags: JSON_THROW_ON_ERROR);
        }
        $labels = array_change_key_case($labels ?? []);
        $locale = strtolower(str_replace('_', '-', $locale));
        do {
            $value = $labels[$locale] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
            $parent = strrpos($locale, '-');
            if ($parent === false) {
                break;
            }
            $locale = substr($locale, 0, $parent);
        } while ($locale !== '');

        return $region->name;
    }

    public static function normalize(string $name): string
    {
        $ascii = Str::transliterate($name, '');
        $latin = preg_replace('/[^a-z0-9]+/', ' ', strtolower($ascii));

        return trim($latin) ?: trim(preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($name)) ?? '');
    }

    public static function aliases(array $names): string
    {
        $aliases = array_values(array_unique(array_filter(array_map(self::normalize(...), $names))));

        return $aliases === [] ? '' : ' '.implode(' | ', $aliases).' ';
    }

    public static function invalidateCache(): void
    {
        Cache::forever(self::CACHE_REVISION, (string) Str::uuid());
    }
}
