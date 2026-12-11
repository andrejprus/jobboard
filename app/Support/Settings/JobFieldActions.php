<?php

namespace App\Support\Settings;

use Closure;

final class JobFieldActions
{
    public static function fields(): array
    {
        static $definition;

        $definition ??= json_decode(file_get_contents(database_path('data/forms/job-field-actions.json')), true, flags: JSON_THROW_ON_ERROR);

        return $definition['fields'];
    }

    public static function allowed(): array
    {
        $fields = self::fields();

        return [
            'hide_clear' => array_column($fields, 'key'),
            'enable_copy' => array_column(array_filter($fields, static fn (array $field): bool => $field['copy'] ?? false), 'key'),
            'enable_reset' => array_column(array_filter($fields, static fn (array $field): bool => isset($field['reset'])), 'key'),
        ];
    }

    public static function settings(mixed $value = null): array
    {
        $allowed = self::allowed();

        return FieldActionSettings::normalize($allowed, $allowed['hide_clear'], $value);
    }

    public static function validate(string $attribute, mixed $value, Closure $fail): void
    {
        FieldActionSettings::validate($value, self::settings($value), $fail);
    }
}
