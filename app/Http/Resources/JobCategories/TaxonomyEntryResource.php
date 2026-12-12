<?php

namespace App\Http\Resources\JobCategories;

use App\Models\JobCategories\OccupationSynonym;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\OccupationPaths;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ReferenceEntry */
final class TaxonomyEntryResource extends JsonResource
{
    public function __construct(ReferenceEntry $entry, private readonly string $locale, private readonly ?string $fallback)
    {
        parent::__construct($entry);
    }

    public function toArray(Request $request): array
    {
        $record = ReferenceCatalog::present($this->resource, $this->kind, locale: $this->locale);
        $record->id = $this->native_id ?? $this->id;
        $record->icon_code = ReferenceCatalog::icon($record, $this->kind);

        return [
            ...(new PublicReferenceEntryResource($record, $this->locale, $this->fallback))->resolve($request),
            'kind' => $this->kind,
            'jobs_count' => $this->whenCounted('jobs'),
            'children_count' => $this->whenCounted('children'),
            'is_essential' => $this->when(isset($this->essential), (bool) ($this->essential ?? false)),
            'relationship' => $this->when(isset($this->narrower_occupation), fn (): string => match (true) {
                $this->resource->getAttribute('directly_related_from') || $this->resource->getAttribute('directly_related_to') => 'related',
                (bool) $this->resource->getAttribute('narrower_occupation') => 'narrower',
                default => 'broader',
            }),
            'paths' => $this->whenLoaded('secondaryBranches', fn () => OccupationPaths::for($this->resource, $this->locale)),
            'aliases' => $this->whenLoaded('synonyms', fn () => $this->synonyms->map(static fn (OccupationSynonym $alias) => [
                'name' => $alias->name, 'kind' => $alias->kind->value, 'locale' => $alias->locale,
            ])->values()),
            'classifications' => $this->whenLoaded('sourceRecords', fn () => $this->sourceRecords
                ->whereIn('source', ['esco', LpkDataset::SOURCE])->map(static fn (ReferenceSourceRecord $source) => [
                    'source' => $source->source, 'version' => $source->version,
                    'code' => $source->classification_code, 'uri' => $source->uri,
                    'isco_code' => substr($source->classification_code ?? '', 0, 4),
                ])->values()),
        ];
    }
}
