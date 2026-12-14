<?php

namespace App\Http\Resources\JobCategories;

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
final class PublicReferenceEntryResource extends JsonResource
{
    public function __construct(
        object $resource,
        private readonly ?string $locale,
        private readonly ?string $fallbackLocale = null,
    ) {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'registry_id' => $this->registry_id,
            'code' => $this->code,
            'name' => ReferenceCatalog::label($this->resource, $this->locale, $this->fallbackLocale, $request->route('kind')),
            'description' => ReferenceCatalog::description($this->resource, $this->locale, $this->fallbackLocale),
            'icon' => ReferenceCatalog::icon($this->resource, $request->route('kind')),
            'parent_id' => $this->parent_id,
            'category_id' => $this->when(isset($this->category_id), $this->category_id ?? null),
            'category_key' => $this->when(isset($this->category_key), $this->category_key ?? null),
            'subcategory_id' => $this->when(isset($this->subcategory_id), $this->subcategory_id ?? null),
            'subcategory_code' => $this->when(isset($this->subcategory_code), $this->subcategory_code ?? null),
            'profession_ids' => $this->when(isset($this->profession_ids), $this->profession_ids ?? []),
            'related_category_ids' => $this->when(isset($this->related_category_ids), $this->related_category_ids ?? []),
            'paths' => $this->when(isset($this->paths), $this->paths ?? []),
            'lpk' => $this->when($this->lpk ?? false, true),
            'sodra_k6' => $this->when(isset($this->sodra_k6), $this->sodra_k6 ?? null),
            'country_id' => $this->when(isset($this->country_id), $this->country_id ?? null),
            'parent_kind' => $this->parent_kind ?? null,
            'sort_order' => (int) $this->sort_order,
            'active' => (bool) $this->active,
            'is_active' => (bool) $this->active,
            'created_at' => ReferenceCatalog::timestamp($this->created_at),
            'updated_at' => ReferenceCatalog::timestamp($this->updated_at),
        ];
    }
}
