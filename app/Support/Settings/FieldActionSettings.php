<?php

namespace App\Support\Settings;

use Closure;

final class FieldActionSettings
{
    public static function appearance(): array
    {
        static $options;

        return $options ??= json_decode(file_get_contents(database_path('data/forms/input-actions.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, list<string>>  $allowed
     * @param  list<string>  $fields
     */
    public static function normalize(array $allowed, array $fields, mixed $value): array
    {
        $options = self::appearance();
        $value = is_array($value) ? $value : [];
        $value = self::migrateIcon($value);
        $settings = [];
        foreach ($allowed as $action => $actionFields) {
            $submitted = $value[$action] ?? [];
            $settings[$action] = is_array($submitted) && array_is_list($submitted)
                ? array_values(array_filter($actionFields, static fn (string $key): bool => in_array($key, $submitted, true)))
                : [];
        }

        return [
            ...$settings,
            'variant' => in_array($value['variant'] ?? null, $options['variants'], true) ? $value['variant'] : $options['variants'][0],
            'clear_icon' => in_array($value['clear_icon'] ?? null, $options['clear_icons'], true) ? $value['clear_icon'] : $options['clear_icons'][0],
            'copy_first' => ($value['copy_first'] ?? false) === true,
            'overrides' => self::overrides($fields, $allowed['enable_copy'], $value['overrides'] ?? []),
        ];
    }

    private static function migrateIcon(array $value): array
    {
        if (($value['clear_icon'] ?? null) === 'tabler:circle-x') {
            $value['clear_icon'] = 'lucide:circle-x';
        }

        return $value;
    }

    public static function overrideOptions(): array
    {
        $appearance = self::appearance();

        return [
            'variant' => $appearance['variants'],
            'clear_icon' => $appearance['clear_icons'],
            'clear_tooltip' => $appearance['clear_tooltips'],
            'copy_first' => [true, false],
        ];
    }

    private static function overrides(array $fields, array $copyable, mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > count($fields)) {
            return [];
        }

        $options = self::overrideOptions();
        $overrides = [];
        foreach ($value as $entry) {
            if (! is_array($entry) || ! in_array($entry['field'] ?? null, $fields, true)) {
                continue;
            }

            $entry = self::migrateIcon($entry);
            $field = $entry['field'];
            $accepted = array_filter($entry, static fn (mixed $value, string|int $key): bool => match ($key) {
                'field' => true,
                'copy_first' => in_array($field, $copyable, true) && is_bool($value),
                default => isset($options[$key]) && in_array($value, $options[$key], true),
            }, ARRAY_FILTER_USE_BOTH);
            if (count($accepted) > 1) {
                $overrides[$field] = $accepted;
            }
        }

        return array_values($overrides);
    }

    public static function validate(mixed $value, array $normalized, Closure $fail): void
    {
        if (! is_array($value) || array_diff_key($value, $normalized) !== []) {
            $fail('validation.in')->translate();

            return;
        }

        foreach ($value as $key => $submitted) {
            $accepted = $normalized[$key];
            $valid = is_array($accepted) && $key !== 'overrides'
                ? is_array($submitted) && array_is_list($submitted) && count($accepted) === count($submitted)
                : $accepted === $submitted;
            if (! $valid) {
                $fail('validation.in')->translate();

                return;
            }
        }
    }
}
