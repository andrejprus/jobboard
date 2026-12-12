<?php

namespace App\Http\Resources\Skills;

use App\Models\Skills\Skill;
use App\Http\Resources\Support\UnwrappedResource;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;

/** @mixin Skill */
final class SkillResource extends UnwrappedResource
{
    public function toArray(Request $request): array
    {
        $reference = $this->resource->relationLoaded('referenceEntry') ? $this->resource->getRelation('referenceEntry') : null;

        return [
            'id' => $this->id,
            'name' => $reference === null ? $this->name : ReferenceCatalog::label(
                $reference, $request->attributes->get('api_locale') ?? app()->getLocale(), fallbackName: $this->name,
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
