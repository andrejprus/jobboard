<?php

namespace App\Support\Settings;

use App\Models\Settings\PlatformSetting;
use App\Support\Icons\LucideIconCatalog;
use Closure;
use Illuminate\Support\Facades\File;
use RuntimeException;

final class PublicHeaderNavigation
{
    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::links());
    }

    /** @return list<string> */
    public static function hidden(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return [];
        }

        return array_values(array_filter(self::dataset()['hideable'], static fn (string $code): bool => in_array($code, $value, true)));
    }

    public static function validateHidden(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) !== count(self::hidden($value))) {
            $fail('validation.in')->translate();
        }
    }

    /** @return array<string, string> */
    public static function icons(mixed $value = null): array
    {
        $result = [];
        foreach (self::codes() as $code) {
            $result[$code] = self::icon($code, $value);
        }

        return $result;
    }

    public static function validateIcons(string $attribute, mixed $value, Closure $fail): void
    {
        $defaults = self::icons();
        $stored = self::icons(PlatformSetting::get('public_header_icons'));
        if (! is_array($value) || count($value) !== count($defaults) || array_diff_key($value, $defaults) !== []
            || ! array_all($value, static fn (mixed $code, string $key): bool => is_string($code) && LucideIconCatalog::selectable($code, $stored[$key] ?? null))) {
            $fail('icons.validation.invalid_code')->translate();
        }
    }

    private static function icon(string $id, mixed $value): string
    {
        $selected = is_array($value) ? ($value[$id] ?? null) : null;

        return is_string($selected) && LucideIconCatalog::contains($selected)
            ? $selected
            : self::links()[$id]['icon'];
    }

    /** @return array<string, array{route: string, labelKey: string, icon: string}> */
    public static function links(): array
    {
        return self::dataset()['links'];
    }

    /** @return array{links: array<string, array{route: string, labelKey: string, icon: string}>, hideable: list<string>} */
    private static function dataset(): array
    {
        return once(static function (): array {
            $dataset = File::json(database_path('data/navigation/public.json'));
            if (($dataset['schema_version'] ?? null) !== 1 || empty($dataset['links']) || ! is_array($dataset['links'])
                || ! is_array($dataset['hideable'] ?? null) || ! array_is_list($dataset['hideable'])
                || ! array_all($dataset['hideable'], static fn (mixed $code): bool => is_string($code) && isset($dataset['links'][$code]))
                || count($dataset['hideable']) !== count(array_unique($dataset['hideable']))) {
                throw new RuntimeException('Invalid public navigation dataset.');
            }

            return $dataset;
        });
    }

    /** @return list<string> */
    public static function order(mixed $value): array
    {
        $codes = self::codes();
        if (! is_array($value) || ! array_is_list($value)) {
            return $codes;
        }

        $stored = array_values(array_unique(array_filter($value, static fn (mixed $code): bool => in_array($code, $codes, true))));

        return [...$stored, ...array_values(array_diff($codes, $stored))];
    }

    public static function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isPermutation($value)) {
            $fail('validation.in')->translate();
        }
    }

    private static function isPermutation(mixed $value): bool
    {
        $codes = self::codes();

        return is_array($value)
            && array_is_list($value)
            && count($value) === count($codes)
            && array_all($value, static fn (mixed $code): bool => in_array($code, $codes, true))
            && count(array_unique($value)) === count($codes);
    }
}
