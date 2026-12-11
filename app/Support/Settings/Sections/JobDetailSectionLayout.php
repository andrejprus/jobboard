<?php

namespace App\Support\Settings\Sections;

use Illuminate\Support\Facades\File;

final readonly class JobDetailSectionLayout
{
    /** @param  list<array{key: string, visible: bool}>  $sections */
    public function __construct(public int $revision, public array $sections) {}

    /** @return list<string> */
    public static function keys(): array
    {
        static $keys;

        return $keys ??= json_decode(File::get(database_path('data/pages/job-details.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function resolve(int $revision = 0, array $stored = []): self
    {
        $allowed = array_fill_keys(self::keys(), true);
        $sections = [];

        foreach ($stored as $entry) {
            $key = $entry['key'] ?? null;
            $visible = $entry['visible'] ?? null;
            if (is_string($key) && isset($allowed[$key]) && is_bool($visible)) {
                $sections[] = ['key' => $key, 'visible' => $visible];
                unset($allowed[$key]);
            }
        }

        foreach (array_keys($allowed) as $key) {
            $sections[] = ['key' => $key, 'visible' => true];
        }

        return new self($revision, $sections);
    }

    /** @return list<string> */
    public static function installedKeys(array $stored): array
    {
        return array_column(array_filter($stored, static fn (mixed $entry): bool => is_array($entry)
            && is_string($entry['key'] ?? null) && is_bool($entry['visible'] ?? null)), 'key');
    }

    /** @return list<string> */
    public function visibleKeys(): array
    {
        return array_column(array_filter($this->sections, fn (array $section): bool => $section['visible']), 'key');
    }
}
