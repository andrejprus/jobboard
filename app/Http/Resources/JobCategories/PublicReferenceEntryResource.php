<?php

namespace App\Http\Resources\JobCategories;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PublicReferenceEntryResource extends JsonResource
{
    public function __construct(object $resource, private readonly ?string $locale)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $labels = json_decode($this->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);

        return [
            'id' => (int) $this->id,
            'registry_id' => $this->registry_id,
            'code' => $this->code,
            'name' => $labels[$this->locale] ?? $this->name,
            'parent_id' => $this->parent_id,
        ];
    }
}
