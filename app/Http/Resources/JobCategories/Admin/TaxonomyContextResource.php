<?php

namespace App\Http\Resources\JobCategories\Admin;

use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ReferenceEntry */
final class TaxonomyContextResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $locale = app()->getLocale();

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
                'label_source' => $this->origin($source, $locale, 'labels'),
                'description_source' => $this->origin($source, $locale, 'description_labels'),
            ])),
            'classifications' => $this->whenLoaded('occupationReferences', fn () => $this->occupationReferences
                ->map(static fn (ReferenceEntry $entry) => [
                    'registry_id' => $entry->id, 'code' => $entry->sourceRecords->firstWhere('source', 'isco-08')->classification_code ?? $entry->code, 'name' => ReferenceCatalog::label($entry, $locale),
                ])),
        ];
    }

    private function origin(ReferenceSourceRecord $source, string $locale, string $field): ?string
    {
        $value = json_decode($this->resource->getAttribute($field) ?? '{}', true, flags: JSON_THROW_ON_ERROR)[$locale] ?? null;
        if (blank($value)) {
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
