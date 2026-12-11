<?php

namespace App\Support\Settings;

use App\Models\Localization\ManagedLocale;

/** Platform-controlled numeric date presentation, keyed by active interface locale. */
final class LocaleDateFormats
{
    public const FORMATS = [
        'year_month_day_dash' => 'yyyy-MM-dd',
        'day_month_year_dot' => 'dd.MM.yyyy',
        'day_month_year_slash' => 'dd/MM/yyyy',
        'month_day_year_slash' => 'MM/dd/yyyy',
        'year_month_day_slash' => 'yyyy/MM/dd',
    ];

    /** @var array<string, string> */
    private const DEFAULTS = [
        'en' => 'month_day_year_slash',
        'lt' => 'year_month_day_dash',
        'lv' => 'day_month_year_dot',
        'et' => 'day_month_year_dot',
        'pl' => 'day_month_year_dot',
        'ru' => 'day_month_year_dot',
        'uk' => 'day_month_year_dot',
        'de' => 'day_month_year_dot',
        'fr' => 'day_month_year_slash',
        'es' => 'day_month_year_slash',
        'it' => 'day_month_year_slash',
        'pt' => 'day_month_year_slash',
    ];

    /** @return list<string> */
    public static function activeLocales(): array
    {
        try {
            $locales = ManagedLocale::query()->where('active', true)->orderBy('code')->pluck('code')->all();
        } catch (\Throwable) {
            $locales = [];
        }

        return $locales ?: array_keys(self::DEFAULTS);
    }

    /** @return array<string, string> */
    public static function defaults(): array
    {
        $formats = [];
        foreach (self::activeLocales() as $locale) {
            $baseLocale = strtolower(explode('-', $locale, 2)[0]);
            $formats[$locale] = self::DEFAULTS[$baseLocale] ?? 'day_month_year_slash';
        }

        return $formats;
    }

    /**
     * Resolve only currently active locales and add defaults for newly activated languages.
     *
     * @return array<string, string>
     */
    public static function resolve(mixed $stored): array
    {
        $stored = is_array($stored) ? $stored : [];
        $formats = [];
        foreach (self::activeLocales() as $locale) {
            $baseLocale = strtolower(explode('-', $locale, 2)[0]);
            $candidate = $stored[$locale] ?? $stored[$baseLocale] ?? self::DEFAULTS[$baseLocale] ?? 'day_month_year_slash';
            $formats[$locale] = is_string($candidate) && array_key_exists($candidate, self::FORMATS)
                ? $candidate : (self::DEFAULTS[$baseLocale] ?? 'day_month_year_slash');
        }

        return $formats;
    }

    public static function validate(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        $active = self::activeLocales();
        if (array_diff(array_keys($value), $active) !== []) {
            return false;
        }

        foreach ($active as $locale) {
            if (! is_string($value[$locale] ?? null) || ! array_key_exists($value[$locale], self::FORMATS)) {
                return false;
            }
        }

        return true;
    }
}
