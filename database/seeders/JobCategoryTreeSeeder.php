<?php

namespace Database\Seeders;

use App\Models\JobCategories\Category;
use App\Models\JobCategories\OccupationBranch;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\EditorialBranches;
use App\Services\JobCategories\OccupationIndex;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\Settings\SystemSeedCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class JobCategoryTreeSeeder extends Seeder
{
    public function run(OccupationIndex $index): void
    {
        $tree = EditorialBranches::read();
        $labels = SystemSeedCatalog::legacyCategoryLabels();
        $now = now();

        DB::transaction(function () use ($tree, $labels, $now, $index): void {
            $native = [];
            foreach (array_keys($tree) as $code) {
                $native[] = ['slug' => $code, 'name' => $labels[$code]['en'], 'created_at' => $now, 'updated_at' => $now];
            }
            Category::query()->insertOrIgnore($native);
            $categories = Category::query()->whereIn('slug', array_keys($tree))->get(['id', 'slug', 'name'])->keyBy('slug');
            $parents = [];
            foreach (array_keys($tree) as $code) {
                $category = $categories->get($code) ?? throw new RuntimeException("Missing JobBoard category {$code}.");
                $parents[$code] = ['name' => $category->name, 'labels' => $labels[$code], 'native_id' => $category->id, 'parent_id' => null];
            }
            $roots = $this->synchronize('categories', $parents, $index);
            $children = [];
            foreach ($tree as $root => $branches) {
                foreach ($branches as $code => $translations) {
                    $children[$code] = [
                        'name' => $translations['en'], 'labels' => $translations, 'parent_id' => $roots->get($root)?->id, 'native_id' => null,
                    ];
                }
            }

            foreach (array_chunk($children, 120, true) as $chunk) {
                $entries = $this->synchronize('subcategories', $chunk, $index);
                $branches = $entries->whereNotNull('parent_id')->map(static fn (ReferenceEntry $entry): array => [
                    'subcategory_id' => $entry->id, 'category_id' => $entry->parent_id,
                ])->values()->all();
                OccupationBranch::query()->insertOrIgnore($branches);
            }
            ReferenceCatalog::initializeCategoryIcons();
        }, attempts: 3);
    }

    /**
     * @param  array<string,array{name:string,labels:array<string,string>,parent_id:int|null,native_id:int|null}>  $defaults
     * @return Collection<string,ReferenceEntry>
     */
    private function synchronize(string $kind, array $defaults, OccupationIndex $index): Collection
    {
        $load = static fn () => ReferenceEntry::query()->where('kind', $kind)->whereIn('code', array_keys($defaults))
            ->withCount('occupationTerms')->get()->keyBy('code');
        $entries = $load();
        $now = now();
        $new = [];
        foreach (array_diff_key($defaults, $entries->all()) as $code => $values) {
            $new[] = [
                ...$values, 'kind' => $kind, 'code' => $code,
                'labels' => json_encode($values['labels'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'search_terms' => OccupationIndex::terms($values['labels']),
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        if ($new !== []) {
            ReferenceEntry::query()->insertOrIgnore($new);
            $entries = $load();
        }

        $update = [];
        $terms = [];
        foreach ($defaults as $code => $values) {
            $entry = $entries->get($code) ?? throw new RuntimeException("Missing JobBoard entry {$code}.");
            $current = json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $merged = $current;
            // Do not restore labels intentionally removed by an administrator.
            if ($entry->created_at == $entry->updated_at && $entry->name === $values['name']
                && ($current['en'] ?? $values['labels']['en']) === $values['labels']['en']) {
                $merged += $values['labels'];
            }
            if ($merged !== $current) {
                $attributes = $entry->getAttributes();
                unset($attributes['occupation_terms_count']);
                $update[] = [
                    ...$attributes, 'labels' => json_encode($merged, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'search_terms' => OccupationIndex::terms($merged),
                ];
            }
            if ($merged !== $current || $entry->occupation_terms_count !== count($merged)) {
                $terms[$entry->id] = $merged;
            }
        }

        if ($update) {
            ReferenceEntry::withoutTimestamps(fn () => ReferenceEntry::query()->upsert($update, ['id'], ['labels', 'search_terms']));
        }
        if ($terms) {
            $index->update($terms);
            OccupationIndex::invalidate();
        }

        return $entries;
    }
}
