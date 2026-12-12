<?php

namespace App\Http\Resources\Geography;

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use Illuminate\Http\Request;

final class LocationSearchResource extends LocationResource
{
    public function toArray(Request $request): array
    {
        [$kind, $class] = match (true) {
            $this->resource instanceof Country => ['country', CountryResource::class],
            $this->resource instanceof Region => ['region', RegionResource::class],
            $this->resource instanceof City => ['city', CityResource::class],
            default => throw new \UnexpectedValueException('Unsupported location model.'),
        };

        return ['kind' => $kind, ...(new $class($this->resource, $this->locale))->resolve($request)];
    }
}
