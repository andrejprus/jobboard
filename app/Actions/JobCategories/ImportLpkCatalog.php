<?php

namespace App\Actions\JobCategories;

use App\Models\JobCategories\Category;
use App\Models\JobCategories\OccupationBranch;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\OccupationAliases;
use App\Services\JobCategories\OccupationIndex;
use App\Support\Settings\SystemSeedCatalog;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * @phpstan-import-type Row from LpkDataset
 */
final readonly class ImportLpkCatalog
{
    private const BATCH = 64;

    public function __construct(private OccupationIndex $index, private OccupationAliases $aliases) {}

    public function run(LpkDataset $dataset, bool $dryRun = false, bool $missingOnly = false): array
    {
        if ($dataset->issues !== []) {
            throw new RuntimeException(implode("\n", $dataset->issues));
        }
        $vocabulary = $this->aliases->forDataset($dataset);
        $previous = SystemSeedCatalog::legacyCategoryLabels();
        $import = function () use ($dataset, $vocabulary, $previous, $dryRun, $missingOnly): array {
            $ids = [];
            $report = ['added' => 0, 'updated' => 0, 'skipped' => 0, 'conflicts' => [], 'manual' => [], 'unmapped' => []];
            $report['unmapped'] = ReferenceEntry::query()->where('kind', 'categories')
                ->whereNotIn('code', array_column($dataset->rows['categories'], 'code'))->orderBy('code')->pluck('code')->all();
            foreach ($dataset->rows as $kind => $rows) {
                foreach (array_chunk($rows, self::BATCH) as $batch) {
                    $codes = array_column($batch, 'code');
                    try {
                        $existing = ReferenceEntry::query()->where('kind', $kind)->whereIn('code', $codes)
                            ->with(['sourceRecords' => static fn ($query) => $query->where('source', LpkDataset::SOURCE)])
                            ->withCount('occupationTerms')->get()->keyBy('code');
                        $native = $kind === 'categories' ? Category::query()->whereIn('slug', $codes)->pluck('id', 'slug')->all() : [];
                        $pending = [];
                        foreach ($batch as $row) {
                            $code = $row['code'];
                            $old = $existing->get($code);
                            $source = $old?->sourceRecords->first();
                            $parent = $row['parent'];
                            $parentId = $parent === null ? null : ($ids[$parent] ?? null);
                            if (($parent !== null && ! array_key_exists($parent, $ids))
                                || ($old && ($old->parent_id !== $parentId || ($parent !== null && $parentId === null)))
                                || ($kind === 'categories' && ($old?->native_id !== ($native[$code] ?? null)
                                    || ($old && (! $old->native_id || (! $source && ! isset($previous[$code]))))))
                                || ($old && ! $source && $kind !== 'categories')
                                || ($source && ($source->classification_code !== $code || $source->uri !== self::uri($kind, $code)))) {
                                $report['conflicts'][] = $kind.':'.$code;

                                continue;
                            }
                            $ids[$code] = $old?->id;
                            $before = json_decode($old->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                            $labels = $this->merge($row, $before, $source, $previous[$code] ?? [], $missingOnly, $report);
                            $metadata = [
                                'hint_ru_latn' => $row['hint'],
                                'esco' => $vocabulary[$code]['esco'] ?? null,
                                'original_lt' => $row['labels']['lt'],
                                'labels' => ($missingOnly ? ($source?->metadata['labels'] ?? []) : []) + self::fingerprints($row['labels']),
                            ];
                            $terms = OccupationIndex::terms([$row['hint'], $vocabulary[$code]['terms'] ?? []]);
                            if ($old && $labels === $before && (int) $old->occupation_terms_count === count($labels)
                                && $source && ($missingOnly || ($source->metadata === $metadata && $source->search_terms === $terms))) {
                                $report['skipped']++;

                                continue;
                            }
                            $report[$old ? 'updated' : 'added']++;
                            $pending[] = [
                                'create_source' => $source === null,
                                'code' => $code, 'parent_id' => $parentId,
                                'name' => $old->name ?? $row['labels']['en'] ?? $row['labels']['lt'],
                                'labels' => $labels, 'metadata' => $metadata, 'terms' => $terms,
                            ];
                        }
                        if ($pending && ! $dryRun) {
                            $this->writeBatch($kind, $pending, $ids, $missingOnly);
                        }
                    } catch (Throwable $failure) {
                        throw new RuntimeException("LPK: $kind [".implode(',', $codes).']', previous: $failure);
                    }
                }
            }
            if (! $dryRun && $report['added'] + $report['updated'] > 0) {
                OccupationIndex::invalidate();
            }

            return $report;
        };

        return $dryRun ? $import() : DB::transaction($import, attempts: 3);
    }

    /** @param Row $row */
    private function merge(array $row, array $current, ?ReferenceSourceRecord $source, array $legacy, bool $missingOnly, array &$report): array
    {
        foreach ($row['labels'] as $locale => $label) {
            $value = $current[$locale] ?? null;
            if ($label === $value) {
                continue;
            }
            $seeded = $source ? ($source->metadata['labels'][$locale] ?? null) === hash('xxh3', (string) $value)
                : ($legacy[$locale] ?? null) === $value;
            if (blank($value) || (! $missingOnly && $seeded)) {
                $current[$locale] = $label;
            } else {
                $report['manual'][$locale.':'.$row['code']] = $label;
            }
        }

        return $current;
    }

    private static function fingerprints(array $labels): array
    {
        return array_map(static fn (string $label): string => hash('xxh3', $label), $labels);
    }

    private static function uri(string $kind, string $code): string
    {
        return 'urn:jobboard:lpk:2023:'.$kind.':'.$code;
    }

    private function writeBatch(string $kind, array $pending, array &$ids, bool $missingOnly): void
    {
        $now = now();
        $codes = array_column($pending, 'code');
        $native = [];
        if ($kind === 'categories') {
            Category::query()->insertOrIgnore(array_map(static fn (array $row): array => [
                'name' => $row['name'], 'slug' => $row['code'], 'created_at' => $now, 'updated_at' => $now,
            ], $pending));
            $native = Category::query()->whereIn('slug', $codes)->pluck('id', 'slug')->all();
        }
        $rows = [];
        foreach ($pending as $entry) {
            $code = $entry['code'];
            $rows[] = [
                'kind' => $kind, 'code' => $code, 'native_id' => $native[$code] ?? null, 'parent_id' => $entry['parent_id'],
                'name' => $entry['name'], 'labels' => self::encode($entry['labels']),
                'search_terms' => OccupationIndex::terms($entry['labels']), 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        ReferenceEntry::query()->upsert($rows, ['kind', 'code'], ['labels', 'search_terms', 'updated_at']);
        $saved = ReferenceEntry::query()->where('kind', $kind)->whereIn('code', $codes)->pluck('id', 'code');
        $identities = $labels = $branches = [];
        foreach ($pending as $entry) {
            $code = $entry['code'];
            $id = $ids[$code] = $saved->get($code) ?? throw new RuntimeException("LPK: $code");
            $labels[$id] = $entry['labels'];
            if ($kind === 'subcategories') {
                $branches[] = ['subcategory_id' => $id, 'category_id' => $entry['parent_id']];
            }
            if ($missingOnly && ! $entry['create_source']) {
                continue;
            }
            $identities[] = [
                'reference_id' => $id, 'source' => LpkDataset::SOURCE, 'version' => '2023', 'uri' => self::uri($kind, $code),
                'classification_code' => $code, 'metadata' => self::encode($entry['metadata']), 'search_terms' => $entry['terms'],
            ];
        }
        if ($branches) {
            OccupationBranch::query()->upsert($branches, ['subcategory_id'], ['category_id']);
        }
        if ($identities) {
            ReferenceSourceRecord::query()->upsert($identities, ['uri'], ['metadata', 'search_terms']);
        }
        $this->index->update($labels);
    }

    private static function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
