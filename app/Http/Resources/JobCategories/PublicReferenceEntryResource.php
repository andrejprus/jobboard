<?php

namespace App\Http\Resources\JobCategories;

use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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
