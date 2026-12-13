<?php

namespace App\Support\Geography;

use App\Rules\Geography\ValidCountryCode;
use DateTimeZone;
use Illuminate\Support\Str;
use RuntimeException;

final class ImportGeographyAttributes
{
    public static function country(array $row): array
    {
        $alpha3 = self::text($row, 'code_alpha3', 3, optional: true);
        $currency = self::text($row, 'currency_code', 3, optional: true);
        if (($alpha3 !== null && ! ValidCountryCode::matchesAlpha3($row['code'], $alpha3))
            || ($currency !== null && ! preg_match('/^[A-Z]{3}$/D', $currency))) {
            throw new RuntimeException(__('runtime.geography.country_currency', ['country' => $row['code']]));
        }

        return [
            'code' => $row['code'],
            'code_alpha3' => $alpha3,
            'currency_code' => $currency,
            'phone_code' => self::text($row, 'phone_code', 40, optional: true),
            'allows_direct_cities' => self::boolean($row, 'allows_direct_cities'),
        ];
    }

    public static function region(array $row): array
    {
        $code = self::text($row, 'code', 80);
        if (! preg_match('/^[A-Z0-9][A-Z0-9-]*$/D', $code) || ! str_starts_with($code, ($row['country_code'] ?? '').'-')) {
            throw new RuntimeException(__('runtime.geography.region_code', ['code' => $code]));
        }

        return ['code' => $code, ...self::identity($row)];
    }

    public static function city(array $row): array
    {
        $population = $row['population'] ?? null;
        if ($population !== null && (! is_int($population) || $population < 0)) {
            throw new RuntimeException(__('runtime.geography.population'));
        }

        $timezone = self::text($row, 'timezone', 100, optional: true);
        static $timezones;
        $timezones ??= array_fill_keys(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true);
        if ($timezone !== null && ! isset($timezones[$timezone])) {
            throw new RuntimeException(__('runtime.geography.timezone', ['timezone' => $timezone]));
        }

        return [
            ...self::identity($row),
            'latitude' => self::coordinate($row, 'latitude', 90),
            'longitude' => self::coordinate($row, 'longitude', 180),
            'population' => $population,
            'timezone' => $timezone,
            'is_capital' => self::boolean($row, 'is_capital'),
            'is_regional_capital' => self::boolean($row, 'is_regional_capital'),
        ];
    }

    /** Keep editorial labels unless they exactly match a superseded value in the release. */
    public static function regionLabels(array $row, array $saved): array
    {
        $labels = self::labels($row);
        $replaced = self::labels(['labels' => $row['replaced_labels'] ?? []]);
        foreach ($saved as $locale => $value) {
            if (is_string($value) && trim($value) !== ''
                && (! isset($labels[$locale]) || $value !== ($replaced[$locale] ?? null))) {
                $labels[$locale] = $value;
            }
        }
        ksort($labels, SORT_STRING);

        return $labels;
    }

    public static function names(array $row, ?object $old, array $aliases = []): array
    {
        $name = self::text($row, 'name', 255);
        $native = self::text($row, 'native_name', 255, optional: true) ?? $name;
        $labels = self::labels($row);
        $alternate = self::alternateNames($row);

        if ($old !== null) {
            $labels = array_replace(json_decode($old->labels, true, flags: JSON_THROW_ON_ERROR), $labels);
            $previous = json_decode($old->alternate_names, true, flags: JSON_THROW_ON_ERROR);
            $alternate = array_values(array_unique([...$previous, ...$alternate, $old->name, $old->native_name]));
        }

        $alternate = array_values(array_diff($alternate, [$name, $native]));
        sort($alternate, SORT_STRING);
        ksort($labels, SORT_STRING);
        $active = self::boolean($row, 'is_active', default: true);
        $sortOrder = $row['sort_order'] ?? 0;
        if (! is_int($sortOrder) || $sortOrder < 0) {
            throw new RuntimeException(__('runtime.geography.sort_order', ['name' => $name]));
        }

        return [
            'name' => $name,
            'native_name' => $native,
            'slug' => self::text($row, 'slug', 255, optional: true) ?? (Str::slug($native) ?: Str::slug($name) ?: 'location'),
            'labels' => json_encode((object) $labels, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'alternate_names' => json_encode($alternate, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'search_name' => GeographyNames::normalize($name),
            'search_aliases' => GeographyNames::aliases([$native, ...array_values($labels), ...$alternate, ...$aliases]),
            'is_active' => (int) ($old->is_active ?? $active),
            'sort_order' => $old->sort_order ?? $sortOrder,
        ];
    }

    public static function text(array $row, string $key, int $max, bool $optional = false): ?string
    {
        $value = $row[$key] ?? null;
        if ($optional && $value === null) {
            return null;
        }
        if (! is_string($value) || trim($value) === '' || mb_strlen($value) > $max) {
            throw new RuntimeException(__('runtime.geography.field', ['field' => $key]));
        }

        return trim($value);
    }

    public static function alternateSearchNames(array $row): array
    {
        $names = array_filter([
            $row['native_name'] ?? null,
            ...array_values(self::labels($row)),
            ...self::alternateNames($row),
        ], is_string(...));

        return array_unique(array_map(GeographyNames::normalize(...), $names));
    }

    private static function identity(array $row): array
    {
        $type = self::text($row, 'type', 48);
        if (! preg_match('/^[a-z][a-z0-9_-]*$/D', $type)) {
            throw new RuntimeException(__('runtime.geography.type', ['type' => $type]));
        }

        return [
            'type' => $type,
            'source' => self::text($row, 'source', 48),
            'external_id' => self::text($row, 'external_id', 100),
        ];
    }

    private static function boolean(array $row, string $key, bool $default = false): int
    {
        $value = $row[$key] ?? $default;
        if (! in_array($value, [false, true, 0, 1], true)) {
            throw new RuntimeException(__('runtime.geography.flag', ['field' => $key]));
        }

        return (int) (bool) $value;
    }

    private static function coordinate(array $row, string $key, int $limit): ?float
    {
        $value = $row[$key] ?? null;
        if ($value !== null && ((! is_int($value) && ! is_float($value)) || ! is_finite($value) || $value < -$limit || $value > $limit)) {
            throw new RuntimeException(__('runtime.geography.coordinate', ['field' => $key]));
        }

        return $value;
    }

    private static function labels(array $row): array
    {
        $labels = $row['labels'] ?? [];
        if (! is_array($labels)) {
            throw new RuntimeException(__('runtime.geography.translation_map'));
        }
        foreach ($labels as $locale => $value) {
            if (! is_string($locale) || ! preg_match('/^[a-z]{2,3}([_-][a-zA-Z0-9]{2,8})*$/D', $locale)
                || ! is_string($value) || trim($value) === '' || mb_strlen($value) > 255) {
                throw new RuntimeException(__('runtime.geography.translation'));
            }
        }

        return $labels;
    }

    private static function alternateNames(array $row): array
    {
        $names = $row['alternate_names'] ?? [];
        if (! is_array($names) || ! array_is_list($names)) {
            throw new RuntimeException(__('runtime.geography.alternate_names'));
        }
        foreach ($names as $name) {
            if (! is_string($name) || trim($name) === '' || mb_strlen($name) > 255) {
                throw new RuntimeException(__('runtime.geography.alternate_name'));
            }
        }

        return $names;
    }
}
