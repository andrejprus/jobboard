<?php

namespace App\Http\Resources\JobCategories\Admin;

use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\OccupationSynonym;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ReferenceEntry */
final class TaxonomyExportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'code' => $this->code,
            'parent_id' => $this->parent_id,
            'active' => (bool) $this->active,
            'sort_order' => $this->sort_order,
            'icon_code' => $this->icon_code,
            'name' => $this->name,
            'labels' => json_decode($this->labels ?? '{}', flags: JSON_THROW_ON_ERROR),
            'description' => $this->description,
            'description_labels' => json_decode($this->description_labels ?? '{}', flags: JSON_THROW_ON_ERROR),
            'aliases' => $this->whenLoaded('synonyms', fn () => $this->synonyms->map(static fn (OccupationSynonym $alias) => [
                'locale' => $alias->locale, 'name' => $alias->name, 'kind' => $alias->kind->value,
                'active' => (bool) $alias->active, 'source' => $alias->source,
            ])),
            'links' => $this->whenLoaded('outgoingLinks', fn () => $this->outgoingLinks->map(static fn (OccupationReferenceLink $link) => [
                'reference_id' => $link->reference_id, 'kind' => $link->kind->value, 'enabled' => $link->enabled,
            ])),
            'sources' => $this->whenLoaded('sourceRecords', fn () => $this->sourceRecords->map(static fn (ReferenceSourceRecord $source) => [
                'source' => $source->source, 'version' => $source->version,
                'uri' => $source->uri, 'classification_code' => $source->classification_code,
            ])),
        ];
    }
}
