<?php

namespace App\Http\Resources\Geography;

use App\Models\Geography\City;
use Illuminate\Http\Request;

/** @mixin City */
final class CityResource extends LocationResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->fields($request, ['timezone' => $this->timezone]),
            'type' => $this->type,
            'source' => $this->source,
            'external_id' => $this->external_id,
            'country_id' => $this->country_id,
            'region_id' => $this->region_id,
            'latitude' => $this->latitude === null ? null : (float) $this->latitude,
            'longitude' => $this->longitude === null ? null : (float) $this->longitude,
            'population' => $this->population,
            'is_capital' => (bool) $this->is_capital,
            'is_regional_capital' => (bool) $this->is_regional_capital,
            'has_children' => false,
            'region' => new RegionResource($this->whenLoaded('region'), $this->locale),
            'country' => new CountryResource($this->whenLoaded('country'), $this->locale),
        ];
    }
}
