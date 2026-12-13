<?php

namespace App\Http\Resources\JobCategories\Admin;

use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read int $id
 * @property-read int|null $registry_id
 * @property-read string $code
 * @property-read string $name
 * @property-read string|null $description
 * @property-read string|null $description_document
 * @property-read int $sort_order
 * @property-read bool $active
 * @property-read int|null $parent_id
 * @property-read string|null $created_at
 * @property-read string|null $updated_at
 */
final class ReferenceEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'icon' => ReferenceCatalog::icon($this->resource, $request->route('kind')),
            'icon_code' => $this->icon_code ?? null,
            'default_icon' => ReferenceCatalog::defaultIcon($this->resource, $request->route('kind')),
            'registry_id' => $this->registry_id === null ? null : (int) $this->registry_id,
            'code' => $this->code,
            'name' => $this->name,
            'labels' => (object) json_decode($this->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR),
            'description' => $this->description,
            'description_labels' => (object) json_decode($this->description_labels ?? '{}', true, flags: JSON_THROW_ON_ERROR),
            'description_document' => $this->when(isset($this->description_document), fn () => json_decode($this->description_document, true, flags: JSON_THROW_ON_ERROR)),
            'sort_order' => (int) $this->sort_order,
            'active' => (bool) $this->active,
            'is_active' => (bool) $this->active,
            'parent_id' => $this->parent_id,
            'lpk' => $this->when($this->lpk ?? false, true),
            'sodra_k6' => $this->when(isset($this->sodra_k6), $this->sodra_k6 ?? null),
            'missing_locales' => $this->when(isset($this->missing_locales), $this->missing_locales ?? []),
            'country_id' => $this->when(isset($this->country_id), $this->country_id ?? null),
            'parent_kind' => $this->parent_kind ?? null,
            'parent_name' => $this->parent_name ?? null,
            'created_at' => ReferenceCatalog::timestamp($this->created_at),
            'updated_at' => ReferenceCatalog::timestamp($this->updated_at),
            'synonyms' => $this->when(isset($this->synonyms), $this->synonyms ?? []),
        ];
    }
}
