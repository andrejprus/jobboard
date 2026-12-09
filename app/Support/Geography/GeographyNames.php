<?php

namespace App\Support\Geography;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class GeographyNames
{
    public const CACHE_REVISION = 'geography:revision';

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
