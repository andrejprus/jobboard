<?php

namespace Database\Seeders;

use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Services\JobCategories\EditorialOccupationLabels;
use App\Services\JobCategories\OccupationIndex;
use App\Support\Settings\EscoDataset;
use App\Support\Settings\ReferenceSearchTerms;
use Illuminate\Database\Seeder;
use Illuminate\Support\LazyCollection;
use RuntimeException;

final class OccupationTranslationsSeeder extends Seeder
{
    /** Import per-attribute changes only when the previous system value is still present. */
    public function run(OccupationIndex $index, ?string $datasetPath = null, ?string $locale = null): void
    {
        $dataset = EscoDataset::open($datasetPath ?? database_path('data/occupations'));
        $translations = EditorialOccupationLabels::open($dataset);
        foreach (['occupations', 'isco', 'skills'] as $name) {
            $records = LazyCollection::make(fn () => $dataset->records($name));
            foreach ($records->chunk(85) as $batch) {
                $recordsWithLabels = [];
                foreach ($batch as $row) {
                    $row['editorial'] = $translations->take($name, $row);
                    foreach ($row['editorial'] as $field => $values) {
                        $row['corrected'][$field] = array_intersect_key($row[$field] ?? [], $values);
                        $row[$field] = $values + ($row[$field] ?? []);
                    }
                    $recordsWithLabels[] = $row;
                }
                $this->synchronize($recordsWithLabels, $index, $dataset->version(), $locale);
            }
        }
        $translations->assertComplete();
    }

    /** @param array<int,array<string,mixed>> $records */
    private function synchronize(array $records, OccupationIndex $index, string $version, ?string $locale): void
    {
        $sources = ReferenceSourceRecord::query()->with(['reference' => fn ($entry) => $entry->withCount('occupationTerms')])
            ->whereIn('uri', array_column($records, 'uri'))->get()->keyBy('uri');
        $entries = $updates = $terms = [];
        foreach ($records as $row) {
            $source = $sources->get($row['uri']) ?? throw new RuntimeException('An ESCO concept has no registered source.');
            $entry = $source->reference ?? throw new RuntimeException('An ESCO concept has no entry.');
            $metadata = $source->metadata;
            $changed = false;

            foreach (['labels' => 'labels', 'descriptions' => 'description_labels'] as $attribute => $field) {
                $previous = json_decode($entry->{$field} ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $localized = $previous;
                foreach ($row[$attribute] ?? [] as $language => $value) {
                    if (($locale !== null && $locale !== $language) || blank($value)) {
                        continue;
                    }
                    $original = $previous[$language] ?? null;
                    $hash = hash('xxh3', $value);
                    $known = $metadata['seeded'][$field][$language] ?? null;
                    $byEditor = $attribute === 'descriptions' && ($entry->description_revisions[$language] ?? null) === 'editor';
                    $canReplace = ! $byEditor && (blank($original) || $original === $value || $known === hash('xxh3', $original)
                        || ($known === null && $original === ($row['corrected'][$attribute][$language] ?? null)));
                    if (isset($row['editorial'][$attribute][$language])) {
                        $provenance = $attribute === 'labels' ? 'translation_sources' : 'description_sources';
                        $metadata[$provenance][$language] = $canReplace ? 'editorial' : 'editor';
                    }
                    if ($canReplace) {
                        $localized[$language] = $value;
                        $metadata['seeded'][$field][$language] = $hash;
                    }
                }
                if ($localized !== $previous) {
                    $entry->forceFill([$field => $this->encode($localized)]);
                    $changed = true;
                }
                if ($field === 'labels' && in_array($entry->kind, OccupationIndex::INDEXED, true)
                    && ($localized !== $previous || $entry->occupation_terms_count !== count($localized))) {
                    $terms[$entry->id] = $localized;
                    $entry->forceFill(['search_terms' => OccupationIndex::terms($localized)]);
                    $changed = true;
                }
            }

            if ($changed) {
                $attributes = $entry->getAttributes();
                unset($attributes['occupation_terms_count']);
                $entries[$entry->id] = $attributes;
            }

            $aliases = $row['synonyms'] ?? [];
            if ($locale === null) {
                $metadata = array_replace($metadata, array_intersect_key($row, array_flip(['parents', 'types', 'regulation', 'related'])));
                $metadata['synonyms'] = $aliases;
            } elseif (isset($aliases[$locale])) {
                $metadata['synonyms'][$locale] = $aliases[$locale];
            }

            if ($source->metadata !== $metadata || $source->version !== $version) {
                $updates[] = [
                    ...$source->getAttributes(), 'version' => $version, 'metadata' => $this->encode($metadata),
                    'search_terms' => $entry->kind === 'professions'
                        ? OccupationIndex::terms($metadata['synonyms'] ?? [])
                        : ReferenceSearchTerms::flatten($metadata['synonyms'] ?? []),
                ];
            }
        }
        if ($entries) {
            ReferenceEntry::withoutTimestamps(fn () => ReferenceEntry::query()
                ->upsert(array_values($entries), ['id'], ['labels', 'description_labels', 'search_terms']));
        }
        if ($updates) {
            ReferenceSourceRecord::query()->upsert($updates, ['uri'], ['metadata', 'version', 'search_terms']);
        }
        if ($terms) {
            $index->update($terms);
        }
    }

    private function encode(array $data): string
    {
        return json_encode((object) $data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
