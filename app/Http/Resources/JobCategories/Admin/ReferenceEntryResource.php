<?php

namespace App\Http\Resources\JobCategories\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ReferenceEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'registry_id' => $this->registry_id === null ? null : (int) $this->registry_id,
            'code' => $this->code,
            'name' => $this->name,
            'labels' => (object) json_decode($this->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR),
            'description' => $this->description,
            'sort_order' => (int) $this->sort_order,
            'active' => (bool) $this->active,
            'parent_id' => $this->parent_id,
        ];
    }
}
