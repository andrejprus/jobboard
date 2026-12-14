<?php

namespace Database\Seeders;

use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\Settings\ReferenceSearchTerms;
use App\Support\Settings\SystemSeedCatalog;
use Illuminate\Database\Seeder;
use RuntimeException;

final class SystemReferencesSeeder extends Seeder
{
    public function run(): void
    {
        $this->installMissing(SystemSeedCatalog::references());
        $this->call(JobCategoryTreeSeeder::class);
    }

    /** @param array<string, array<string, array{name: string, labels: array<string, string>}>> $catalog */
    public function installMissing(array $catalog): void
    {
        $now = now();
        foreach ($catalog as $kind => $references) {
            if (! in_array($kind, ReferenceCatalog::KINDS, true)) {
                throw new RuntimeException("Unknown system reference kind [{$kind}].");
            }
            $present = ReferenceEntry::query()->where('kind', $kind)->pluck('id', 'code');
            $rows = [];
            foreach ($references as $code => $entry) {
                if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$/D', $code) || trim($entry['name']) === '') {
                    throw new RuntimeException("Invalid system reference [{$kind}/{$code}].");
                }
                if ($present->has($code)) {
                    continue;
                }

                $name = $entry['name'];
                $native = match ($kind) {
                    'categories' => Category::query()->firstOrCreate(['slug' => $code], ['name' => $name]),
                    'employment_types' => JobType::query()->firstOrCreate(['slug' => $code], ['name' => $name]),
                    default => null,
                };
                $labels = $native === null || $native->name === $name ? $entry['labels'] : [];
                $rows[] = [
                    'kind' => $kind, 'code' => $code, 'native_id' => $native?->id, 'name' => $native->name ?? $name,
                    'labels' => json_encode((object) $labels, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'search_terms' => ReferenceSearchTerms::flatten($labels),
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 100) as $batch) {
                ReferenceEntry::query()->insertOrIgnore($batch);
            }
        }
    }
}
