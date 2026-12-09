<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Geography\SearchCitiesRequest;
use App\Http\Requests\Geography\SearchLocationsRequest;
use App\Http\Resources\Geography\CityResource;
use App\Http\Resources\Geography\CountryResource;
use App\Http\Resources\Geography\LocationSearchResource;
use App\Http\Resources\Geography\RegionResource;
use App\Support\Geography\SearchLocationsQuery;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class GeographyController
{
    public function __construct(private SearchLocationsQuery $locations) {}

    public function countries(SearchLocationsRequest $request): AnonymousResourceCollection
    {
        return CountryResource::collection($this->locations->branch('country', $request->validated(), $this->admin($request)));
    }

    public function country(SearchLocationsRequest $request, string $country): CountryResource
    {
        return new CountryResource($this->locations->detail('country', $country, $this->admin($request)));
    }

    public function regions(SearchLocationsRequest $request, string $country): AnonymousResourceCollection
    {
        $admin = $this->admin($request);
        $parent = $this->locations->country($country, $admin);

        return RegionResource::collection($this->locations->branch('region', $request->validated(), $admin, $parent));
    }

    public function region(SearchLocationsRequest $request, int $region): RegionResource
    {
        return new RegionResource($this->locations->detail('region', $region, $this->admin($request)));
    }

    public function regionCities(SearchCitiesRequest $request, int $region): AnonymousResourceCollection
    {
        $admin = $this->admin($request);
        $parent = $this->locations->available('region', $admin)->findOrFail($region);

        return CityResource::collection($this->locations->branch('city', $request->validated(), $admin, $parent));
    }

    public function countryCities(SearchCitiesRequest $request, string $country): AnonymousResourceCollection
    {
        $admin = $this->admin($request);
        $parent = $this->locations->country($country, $admin);

        return CityResource::collection($this->locations->branch('city', $request->validated(), $admin, $parent));
    }

    public function city(SearchLocationsRequest $request, int $city): CityResource
    {
        return new CityResource($this->locations->detail('city', $city, $this->admin($request)));
    }

    public function search(SearchLocationsRequest $request): AnonymousResourceCollection
    {
        return LocationSearchResource::collection($this->locations->search($request->validated(), $this->admin($request)));
    }

    private function admin(SearchLocationsRequest $request): bool
    {
        return $request->routeIs('audience.admin.geography.*');
    }
}
