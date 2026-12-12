<?php

namespace App\Services\Localization;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

final class UiLanguageCatalog
{
    private const GROUPS = [
        'common', 'navigation', 'auth', 'jobs', 'candidates', 'companies', 'applications', 'resumes',
        'recruitment', 'interviews', 'offers', 'messages', 'notifications', 'dashboard', 'analytics',
        'reports', 'moderation', 'admin', 'settings', 'validation', 'errors', 'accessibility', 'seo',
    ];

    /** @return array<string, string> */
    public function entries(string $locale, bool $includeIconNames = true): array
    {
        return once(function () use ($locale, $includeIconNames): array {
            if (! preg_match('/\A'.ManagedLanguage::CODE.'\z/', $locale)) {
                return [];
            }

            $path = resource_path("js/localization/locales/{$locale}.json");
            $frontend = is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
            $loader = app('translator')->getLoader();
            $files = $loader instanceof PublishedTranslationManager ? $loader->filesOnly() : $loader;
            $enums = $files->load($locale, 'enums');
            $icons = $files->load($locale, 'icons');
            $platform = [];
            if ($includeIconNames) {
                $names = database_path("data/icons/locales/{$locale}.json");
                if (is_file($names)) {
                    $platform['icon_names'] = json_decode(file_get_contents($names), true, flags: JSON_THROW_ON_ERROR);
                }
            }
            foreach (['platform_theme', 'platform_sections', 'platform_datasets', 'platform_quality', 'seo_admin'] as $group) {
                $platform[$group] = $files->load($locale, $group);
            }
            $translations = $files->load($locale, 'translations');
            $frontendTranslations = [
                'settings' => $translations['settings'] ?? [],
                'fields' => Arr::only($translations['fields'] ?? [], ['fallback', 'localized_names']),
                'machine' => ['errors' => $translations['machine']['errors'] ?? []],
            ];

            return array_filter([...$frontend, ...Arr::dot(['enums' => $enums, 'icons' => $icons, 'translations' => $frontendTranslations, ...$platform])], self::translated(...));
        });
    }

    /** @return list<string> */
    public function groups(): array
    {
        return array_values(array_unique([
            ...self::GROUPS, 'icon_names',
            ...array_map(static fn (string $key): string => Str::before($key, '.'), array_keys($this->entries('en', includeIconNames: false))),
        ]));
    }

    public static function translated(mixed $message): bool
    {
        return is_string($message) && trim($message) !== '';
    }
}
