<?php

namespace App\Support\Admin;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;

final class ManagedLanguage
{
    public const CODE = '[a-z]{2,3}(?:-[a-zA-Z]{2,4})?';

    public function latest(string $locale, ?int $version = null): ?object
    {
        return DB::table('translation_versions')->where('locale', $locale)
            ->when($version, fn ($q) => $q->where('version', $version))
            ->latest('version')->first(['version', 'entries', 'created_at']);
    }

    public function entries(?object $version): array
    {
        return $version ? json_decode($version->entries, true, flags: JSON_THROW_ON_ERROR) : [];
    }

    public function baseline(): array
    {
        $base = [];
        foreach (['validation', 'auth', 'pagination', 'passwords'] as $group) {
            $lines = Lang::get($group, [], 'en');
            if (is_array($lines)) {
                $base += Arr::dot([$group => $lines]);
            }
        }

        return array_filter($base, 'is_string');
    }

    public function coverage(object $language): array
    {
        $base = $this->baseline();
        $defaultLocale = DB::table('managed_languages')->where('is_default', true)->value('code');
        $defaultEntries = $this->entries($this->latest($defaultLocale));
        $available = [...($language->code === 'en' ? $base : []), ...$this->entries($this->latest($language->code))];
        $missing = array_diff_key([...$base, ...$defaultEntries], $available);

        return [
            'code' => $language->code, 'name' => $language->name,
            'active' => (bool) $language->active, 'is_default' => (bool) $language->is_default,
            'translation_percent' => round(100 * (1 - count($missing) / max(1, count($base + $defaultEntries))), 1),
            'missing' => array_keys($missing),
        ];
    }
}
