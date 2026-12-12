<?php

namespace Database\Seeders;

use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Services\JobCategories\OccupationIndex;
use App\Support\Settings\EscoDataset;
use App\Support\Settings\ReferenceSearchTerms;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use RuntimeException;

final class CompanyIndustryClassificationSeeder extends Seeder
{
    private const SOURCE = 'nace-2-1';

    public function run(?string $datasetPath = null): void
    {
        $dataset = EscoDataset::open($datasetPath ?? database_path('data/occupations'));
        $translations = json_decode(file_get_contents(database_path('data/company-management/nace-translations.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($translations['metadata'] as $locale => $details) {
            if (! isset($details['file'])) {
                continue;
            }
            $path = database_path('data/'.$details['file']);
            if (! is_file($path) || ! hash_equals($details['sha256'], (string) hash_file('sha256', $path))) {
                throw new RuntimeException("Invalid NACE translation file for {$locale}.");
            }
            $codes = [];
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                [$code, $name] = explode("\t", $line, 2);
                if (isset($codes[$code]) || ! isset($translations['codes'][$code]) || ! str_starts_with($name, $code.' ')) {
                    throw new RuntimeException("Invalid NACE translation for {$code} in {$locale}.");
                }
                $translations['codes'][$code][$locale] = $name;
                $codes[$code] = true;
            }
            if (count($codes) !== $details['rows'] || count($codes) !== count($translations['codes'])) {
                throw new RuntimeException("Incomplete NACE translation for {$locale}.");
            }
        }
        $index = app(OccupationIndex::class);
        DB::transaction(function () use ($dataset, $translations, $index): void {
            $parents = [];
            $ids = ReferenceSourceRecord::query()->where('source', self::SOURCE)->pluck('reference_id', 'uri')->all();
            foreach (LazyCollection::make(fn () => $dataset->records('nace'))->chunk(75) as $group) {
                $known = ReferenceSourceRecord::query()->with('reference')->where('source', self::SOURCE)
                    ->whereIn('uri', $group->pluck('uri'))->get()->keyBy('uri');
                $entries = $sources = $updates = [];
                foreach ($group as $row) {
                    $uri = $row['uri'];
                    $code = $row['code'];
                    $local = $translations['codes'][$code] ?? [];
                    $base = $row['labels'] + array_intersect_key($local, $translations['metadata']);
                    $source = $known->get($uri);
                    $entry = $source?->reference;
                    if ($source && ($source->classification_code !== $code || $entry?->kind !== 'industries')) {
                        throw new RuntimeException("NACE identity mismatch for {$uri}.");
                    }
                    $saved = json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                    $labels = $saved + $base;
                    foreach (array_keys($translations['metadata']) as $language) {
                        $previous = $local['previous_'.$language.'_sha256'] ?? null;
                        if ($previous && isset($saved[$language], $base[$language])
                            && hash_equals($previous, hash('sha256', $saved[$language]))) {
                            $labels[$language] = $base[$language];
                        }
                    }
                    $values = ['labels' => $this->json($labels), 'search_terms' => OccupationIndex::terms($labels)];
                    $key = 'nace-'.strtolower(Str::afterLast($uri, '/'));
                    if (! $entry) {
                        $entries[] = ['kind' => 'industries', 'code' => $key, 'name' => $base['en'],
                            ...$values, 'created_at' => now(), 'updated_at' => now()];
                        if (isset($row['parents'][0])) {
                            $parents[$uri] = $row['parents'][0];
                        }
                    } elseif ($saved !== $labels) {
                        $updates[] = [...$entry->getAttributes(), ...$values];
                    }
                    $metadata = $source->metadata ?? [];
                    $provenance = [];
                    foreach (array_intersect_key($local, $translations['metadata']) as $language => $text) {
                        $provenance[$language] = match (true) {
                            isset($row['labels'][$language]) => 'eurostat',
                            $text !== $labels[$language] => 'editor',
                            default => $translations['metadata'][$language]['status'],
                        };
                    }
                    $metadata['parents'] = $row['parents'] ?? [];
                    $metadata['translation_sources'] = $provenance;
                    $metadata['machine_translated_locales'] = array_keys($provenance, 'machine_draft', true);
                    if (! $source || $source->metadata !== $metadata) {
                        $sources[$uri] = [
                            'reference_id' => $entry?->id, 'source' => self::SOURCE, 'version' => $dataset->version(),
                            'uri' => $uri, 'classification_code' => $code, 'metadata' => $this->json($metadata),
                            'search_terms' => ReferenceSearchTerms::flatten($row['synonyms'] ?? []),
                        ];
                    }
                }
                if ($entries) {
                    ReferenceEntry::query()->insertOrIgnore($entries);
                    $byCode = ReferenceEntry::query()->where('kind', 'industries')->whereIn('code', array_column($entries, 'code'))->pluck('id', 'code');
                    foreach ($sources as $uri => $identity) {
                        $ids[$uri] ??= $byCode->get('nace-'.strtolower(Str::afterLast($uri, '/'))) ?? throw new RuntimeException("Missing NACE entry {$uri}.");
                        $sources[$uri]['reference_id'] = $ids[$uri];
                    }
                }
                if ($updates) {
                    ReferenceEntry::query()->upsert($updates, ['id'], ['labels', 'search_terms', 'updated_at']);
                    $index->update(collect($updates)->mapWithKeys(static fn (array $row) => [
                        $row['id'] => json_decode($row['labels'], true, flags: JSON_THROW_ON_ERROR),
                    ])->all());
                }
                if ($sources) {
                    ReferenceSourceRecord::query()->upsert(array_values($sources), ['uri'], ['metadata', 'search_terms']);
                }
            }

            foreach (array_chunk($parents, 100, true) as $chunk) {
                $parentIds = [];
                foreach ($chunk as $uri => $parent) {
                    $parentIds[$ids[$uri]] = $ids[$parent] ?? throw new RuntimeException("Unknown NACE parent {$parent}.");
                }
                $rows = ReferenceEntry::query()->whereKey(array_keys($parentIds))->whereNull('parent_id')->get()
                    ->map(static fn (ReferenceEntry $entry): array => [...$entry->getAttributes(), 'parent_id' => $parentIds[$entry->id]])->all();
                if ($rows) {
                    ReferenceEntry::query()->upsert($rows, ['id'], ['parent_id', 'updated_at']);
                }
            }
        }, attempts: 3);
    }

    private function json(array $translations): string
    {
        return json_encode((object) $translations, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
