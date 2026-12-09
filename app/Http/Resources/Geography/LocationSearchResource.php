<?php

namespace App\Http\Resources\Geography;

use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class LocationSearchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        [$kind, $class] = match (true) {
            $this->resource instanceof Country => ['country', CountryResource::class],
            $this->resource instanceof Region => ['region', RegionResource::class],
            $this->resource instanceof City => ['city', CityResource::class],
        };

        return ['kind' => $kind, ...(new $class($this->resource))->resolve($request)];
    }
}
