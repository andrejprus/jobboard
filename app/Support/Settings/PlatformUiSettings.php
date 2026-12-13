<?php

namespace App\Support\Settings;

use App\Rules\Settings\IconCode;
use Illuminate\Validation\Rule;

final class PlatformUiSettings
{
    public const OPTIONS = [
        'ui_density' => ['compact', 'comfortable'],
        'ui_card_radius' => ['standard', 'soft'],
        'ui_motion' => ['standard', 'fast'],
        'ui_sidebar_default' => ['expanded', 'collapsed'],
    ];

    private const BRAND_ICON_DEFAULT = 'jobs';

    private const LEGACY_BRAND_ICONS = ['jobs', 'companies'];

    private const FLAGS = [
        'ui_navigation_search', 'ui_home_categories', 'ui_home_companies',
        'ui_job_preview', 'ui_search_salary', 'ui_company_navigation',
    ];

    /** @return array<string, mixed> */
    public static function publicValues(array $resolved): array
    {
        return [
            'maintenance_banner' => $resolved['maintenance_banner'],
            'public_header_order' => $resolved['public_header_order'],
            'public_header_icons' => $resolved['public_header_icons'],
            'public_header_hidden' => $resolved['public_header_hidden'],
            'date_formats' => $resolved['date_formats'],
            ...self::values($resolved),
        ];
    }

    /** @return array<string, string|bool> */
    public static function values(array $stored = []): array
    {
        $safe = [];
        foreach (self::OPTIONS as $key => $allowed) {
            $value = $stored[$key] ?? null;
            $safe[$key] = is_string($value) && in_array($value, $allowed, true) ? $value : $allowed[0];
        }
        $icon = $stored['ui_brand_icon'] ?? null;
        $safe['ui_brand_icon'] = is_string($icon) && new IconCode(self::LEGACY_BRAND_ICONS)->allows($icon)
            ? $icon : self::BRAND_ICON_DEFAULT;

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
        $fields['ui_brand_icon'] = [
            'type' => 'string', 'default' => self::BRAND_ICON_DEFAULT,
            'rules' => ['bail', 'required', 'string', 'max:120', new IconCode(self::LEGACY_BRAND_ICONS)],
        ];

        foreach (self::FLAGS as $key) {
            $fields[$key] = [
                'type' => 'bool', 'default' => true,
                'rules' => ['required', 'boolean:strict'],
            ];
        }

        return $fields;
    }
}
