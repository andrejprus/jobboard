<?php

namespace App\Support\Settings;

use Illuminate\Validation\Rule;

final class PlatformUiSettings
{
    public const OPTIONS = [
        'ui_density' => ['compact', 'comfortable'],
        'ui_card_radius' => ['standard', 'soft'],
        'ui_motion' => ['standard', 'fast'],
        'ui_sidebar_default' => ['expanded', 'collapsed'],
        'ui_brand_icon' => ['jobs', 'companies'],
    ];

    private const FLAGS = [
        'ui_navigation_search', 'ui_home_categories', 'ui_home_companies',
        'ui_job_preview', 'ui_search_salary', 'ui_company_navigation',
    ];

    /** @return array<string, string|bool> */
    public static function values(array $stored = []): array
    {
        $safe = [];
        foreach (self::OPTIONS as $key => $allowed) {
            $value = $stored[$key] ?? null;
            $safe[$key] = is_string($value) && in_array($value, $allowed, true) ? $value : $allowed[0];
        }
        foreach (self::FLAGS as $key) {
            $value = $stored[$key] ?? null;
            $safe[$key] = is_bool($value) ? $value : true;
        }

        return $safe;
    }

    /** @return array<string, array{type: 'string'|'bool', default: string|bool, rules: list<mixed>}> */
    public static function fields(): array
    {
        $fields = [];
        foreach (self::OPTIONS as $key => $allowed) {
            $fields[$key] = [
                'type' => 'string', 'default' => $allowed[0],
                'rules' => ['required', 'string', Rule::in($allowed)],
            ];
        }
        foreach (self::FLAGS as $key) {
            $fields[$key] = [
                'type' => 'bool', 'default' => true,
                'rules' => ['required', 'boolean:strict'],
            ];
        }

        return $fields;
    }
}
