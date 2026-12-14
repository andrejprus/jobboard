<?php

namespace App\Http\Resources\Geography;

use App\Models\Geography\Country;
use Illuminate\Http\Request;

/** @mixin Country */
final class CountryResource extends LocationResource
{
    public function toArray(Request $request): array
    {
        $regions = (int) ($this->regions_count ?? 0);
        $cities = (int) ($this->cities_count ?? 0) + (int) ($this->direct_cities_count ?? 0);

        return [
            ...$this->fields($request),
            'code' => $this->code,
            'code_alpha3' => $this->code_alpha3,
            'currency_code' => $this->currency_code,
            'phone_code' => $this->phone_code,
            'allows_direct_cities' => (bool) $this->allows_direct_cities,
            'regions_count' => $this->whenCounted('regions'),
            'cities_count' => $this->when(isset($this->cities_count), $cities),
            'has_children' => $regions > 0 || $cities > 0,
        ];
    }
}
