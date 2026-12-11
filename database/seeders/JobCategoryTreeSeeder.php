<?php

namespace Database\Seeders;

use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Support\Settings\SystemSeedCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

final class JobCategoryTreeSeeder extends Seeder
{
    private const LOCALES = ['lt', 'ru', 'de', 'es', 'et', 'fr', 'it', 'lv', 'pl', 'pt', 'uk'];

    public function run(): void
    {
        $known = SystemSeedCatalog::references()['categories'];
        $lines = file(database_path('data/occupations/jobboard-branches.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $translations = file(database_path('data/occupations/jobboard-root-labels.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false || $translations === false) {
            throw new RuntimeException('JobBoard occupation branches are missing.');
        }
        $labels = [];
        foreach ($translations as $translation) {
            $localized = explode('|', $translation);
            $code = array_shift($localized);
            $labels[$code] = array_combine(self::LOCALES, $localized);
        }

        $now = now();
        foreach ($lines as $line) {
            [$code, $name, $children] = explode('|', $line, 3);
            $native = Category::query()->firstOrCreate(['slug' => $code], ['name' => $name]);
            $knownLabels = $known[$code]['labels'] ?? [];
            $previous = [...array_intersect_key($labels[$code] ?? [], ['lt' => true, 'ru' => true]), ...$knownLabels];
            $defaults = ['en' => $native->name, ...($labels[$code] ?? []), ...$knownLabels];
            $parent = ReferenceEntry::unguarded(fn () => ReferenceEntry::query()->firstOrCreate(['kind' => 'categories', 'code' => $code], [
                'name' => $native->name,
                'native_id' => $native->id,
                'labels' => json_encode($defaults, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]));
            $current = json_decode($parent->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $merged = $current + $defaults;
            if ($parent->name === $name && ($current == $knownLabels || $current == $previous) && $current !== $merged) {
                ReferenceEntry::withoutTimestamps(fn () => $parent->forceFill([
                    'labels' => json_encode($merged, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ])->save());
            }
            $rows = [];
            foreach (explode(';', $children) as $child) {
                $rows[] = [
                    'kind' => 'subcategories', 'code' => $code.'--'.Str::slug($child), 'parent_id' => $parent->id,
                    'name' => $child, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
            ReferenceEntry::query()->insertOrIgnore($rows);
        }
    }
}
