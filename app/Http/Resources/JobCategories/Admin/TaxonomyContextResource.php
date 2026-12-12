<?php

namespace App\Http\Resources\JobCategories\Admin;

use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ReferenceEntry */
final class TaxonomyContextResource extends JsonResource
{
    /** @param list<string> $locales */
    public function __construct(ReferenceEntry $entry, private readonly array $locales)
    {
        parent::__construct($entry);
    }

    public function toArray(Request $request): array
    {
        $locale = app()->getLocale();
        $labels = (array) json_decode($this->resource->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $descriptions = (array) json_decode($this->resource->description_labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);

        return [
            'registry_id' => $this->id,
            'name' => ReferenceCatalog::label($this->resource, $locale),
            'kind' => $this->kind,
            'code' => $this->code,
            'description_origin' => $this->resource->descriptionOrigin($locale),
            'active' => (bool) $this->active,
            'merge_eligible' => (bool) $this->resource->getAttribute('merge_eligible'),
            'canonical_id' => $this->whenLoaded('merge', fn () => $this->merge?->canonical_id),
            'sources' => $this->whenLoaded('sourceRecords', fn () => $this->sourceRecords->map(fn (ReferenceSourceRecord $source) => [
                'source' => match ($source->source) {
                    LpkDataset::SOURCE => 'LPK',
                    'isco-08' => 'ISCO-08',
                    'nace-2-1' => 'NACE Rev. 2.1',
                    'esco' => 'ESCO',
                    default => $source->source,
                }, 'uri' => $source->uri, 'version' => $source->version,
                'code' => $source->classification_code,
                'label_source' => $this->origin($source, $locale, 'labels', $labels[$locale] ?? null),
                'description_source' => $this->origin($source, $locale, 'description_labels', $descriptions[$locale] ?? null),
            ])),
            'translation_origins' => $this->whenLoaded('sourceRecords', fn () => $this->translationOrigins($labels, $descriptions)),
            'classifications' => $this->whenLoaded('occupationReferences', fn () => $this->occupationReferences
                ->map(static fn (ReferenceEntry $entry) => [
                    'registry_id' => $entry->id, 'code' => $entry->sourceRecords->firstWhere('source', 'isco-08')->classification_code ?? $entry->code, 'name' => ReferenceCatalog::label($entry, $locale),
                ])),
        ];
    }

    /**
     * @param  array<string,mixed>  $labels
     * @param  array<string,mixed>  $descriptions
     * @return list<array{locale:string,label_source:string|null,description_source:string|null}>
     */
    private function translationOrigins(array $labels, array $descriptions): array
    {
        $sources = $this->sourceRecords;

        return array_map(fn (string $language) => [
            'locale' => $language,
            'label_source' => $this->translationOrigin($sources, $language, 'labels', $labels[$language] ?? null),
            'description_source' => $this->translationOrigin($sources, $language, 'description_labels', $descriptions[$language] ?? null),
        ], $this->locales);
    }

    /** @param Collection<int, ReferenceSourceRecord> $sources */
    private function translationOrigin(Collection $sources, string $locale, string $field, mixed $value): ?string
    {
        if (! is_string($value) || blank($value)) {
            return null;
        }
        if ($field === 'description_labels' && ($origin = $this->resource->descriptionOrigin($locale)) !== null) {
            return $origin;
        }
        $statuses = $sources->map(fn (ReferenceSourceRecord $source) => $this->origin($source, $locale, $field, $value));
        foreach (['official', 'editorial', 'editor'] as $status) {
            if ($statuses->containsStrict($status)) {
                return $status;
            }
        }

        return 'unverified';
    }

    private function origin(ReferenceSourceRecord $source, string $locale, string $field, mixed $value): ?string
    {
        if (! is_string($value) || blank($value)) {
            return null;
        }
        if ($field === 'description_labels' && ($origin = $this->resource->descriptionOrigin($locale)) !== null) {
            return $origin;
        }
        $metadata = $source->metadata ?? [];
        $verified = $metadata['seeded'][$field][$locale] ?? ($field === 'labels' ? ($metadata['labels'][$locale] ?? null) : null);
        if ($verified !== null && $verified !== hash('xxh3', $value)) {
            return 'editor';
        }
        if ($source->source === LpkDataset::SOURCE && $verified !== null) {
            return $locale === 'lt' ? 'official' : 'editorial';
        }

        $key = $field === 'labels' ? 'translation_sources' : 'description_sources';

        return match ($metadata[$key][$locale] ?? null) {
            'editor' => 'editor',
            'editorial' => 'editorial',
            'official', 'eurostat' => 'official',
            default => ($verified !== null && in_array($source->source, ['esco', 'isco-08'], true)) ? 'official' : 'unverified',
        };
    }
}
