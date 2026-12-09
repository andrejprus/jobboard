<?php

namespace App\Http\Resources\Geography;

use Illuminate\Http\Request;

final class RegionResource extends LocationResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->fields(),
            'code' => $this->code,
            'type' => $this->type,
            'source' => $this->source,
            'external_id' => $this->external_id,
            'country_id' => $this->country_id,
            'cities_count' => $this->whenCounted('cities'),
            'has_children' => ((int) ($this->cities_count ?? 0)) > 0,
            'country' => new CountryResource($this->whenLoaded('country'), $this->locale),
        ];
    }
}
