<?php

namespace App\Support\Settings;

use Closure;

final class ProfessionalProfileForm
{
    public const DEFAULT_HEADLINE_LABEL = 'headline';

    /** @return array<string, string> */
    public static function headlineLabels(): array
    {
        return self::definition()['headline_labels'];
    }

    /** @return list<string> */
    public static function fields(): array
    {
        return array_column(self::definition()['fields'], 'key');
    }

    public static function actionSettings(mixed $value = null): array
    {
        $definition = self::definition();
        $options = $definition['input_actions'];
        $keys = self::fields();
        $copyable = array_column(array_filter($definition['fields'], static fn (array $field): bool => in_array($field['type'], $options['copy_types'], true)), 'key');

        return FieldActionSettings::normalize([
            'hide_clear' => array_values(array_diff($keys, ['headline'])),
            'enable_copy' => $copyable,
        ], $keys, $value);
    }

    public static function validateActionSettings(string $attribute, mixed $value, Closure $fail): void
    {
        FieldActionSettings::validate($value, self::actionSettings($value), $fail);
    }

    /** @return array{code: string, version: int, fields: list<array<string, mixed>>} */
    public static function configuration(string $headlineLabel, int $headlineMax, bool $headlineClearable, array $actions): array
    {
        $definition = self::definition();
        $label = $definition['headline_labels'][$headlineLabel];
        $overrides = array_column($actions['overrides'], null, 'field');

        return [
            'code' => $definition['code'],
            'version' => $definition['version'],
            'fields' => array_map(static function (array $field) use ($label, $headlineMax, $headlineClearable, $actions, $overrides): array {
                $key = $field['key'];
                $appearance = $overrides[$key] ?? [];
                if ($key === 'headline') {
                    $field = [...$field, 'labelKey' => $label, 'maxlength' => $headlineMax];
                }

                return [
                    ...$field,
                    'clearable' => $key === 'headline' ? $headlineClearable : ! in_array($key, $actions['hide_clear'], true),
                    'copyable' => in_array($key, $actions['enable_copy'], true),
                    'actionVariant' => $appearance['variant'] ?? $actions['variant'],
                    'clearIcon' => $appearance['clear_icon'] ?? $actions['clear_icon'],
                    'clearTooltip' => $appearance['clear_tooltip'] ?? FieldActionSettings::appearance()['clear_tooltips'][0],
                    'copyFirst' => $appearance['copy_first'] ?? $actions['copy_first'],
                ];
            }, $definition['fields']),
        ];
    }

    /** @return array{code: string, version: int, fields: list<array<string, mixed>>, headline_labels: array<string, string>, input_actions: array<string, list<string>>} */
    private static function definition(): array
    {
        static $definition;

        return $definition ??= json_decode(file_get_contents(database_path('data/forms/candidate-professional.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
