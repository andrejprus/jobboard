<?php

namespace App\Http\Resources\JobCategories\Admin;

use App\Models\JobCategories\OccupationSynonym;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OccupationSynonym */
final class OccupationSynonymResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'locale' => $this->locale,
            'kind' => $this->kind->value,
            'source' => $this->source,
            'active' => (bool) $this->active,
            'revision' => $this->revision(),
        ];
    }
}
