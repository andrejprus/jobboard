<?php

namespace App\Services\Localization;

use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Spatie\TranslationLoader\TranslationLoaders\TranslationLoader;

final class PublishedTranslationLoader implements TranslationLoader
{
    private array $publications = [];

    public function prime(array $locales, Collection $publications): void
    {
        foreach ($locales as $locale) {
            $this->publications[$locale] = $publications->get($locale, []);
        }
    }

    public function clear(): void
    {
        $this->publications = [];
    }

    public function loadTranslations(string $locale, string $group, ?string $namespace = null): array
    {
        if ($group === '*') {
            return [];
        }

        $lines = [];
        $prefix = ($namespace === null || $namespace === '*' ? '' : $namespace.'::').$group.'.';
        foreach ($this->publications[$locale] ?? [] as $key => $value) {
            if (str_starts_with($key, $prefix) && UiLanguageCatalog::translated($value)) {
                Arr::set($lines, substr($key, strlen($prefix)), $value);
            }
        }

        return $lines;
    }
}
