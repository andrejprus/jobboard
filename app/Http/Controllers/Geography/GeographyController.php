<?php

namespace App\Http\Controllers\Geography;

use App\Http\Requests\Geography\SearchCitiesRequest;
use App\Http\Requests\Geography\SearchLocationsRequest;
use App\Http\Resources\Geography\CityResource;
use App\Http\Resources\Geography\CountryResource;
use App\Http\Resources\Geography\LocationSearchResource;
use App\Http\Resources\Geography\RegionResource;
use App\Queries\Geography\SearchLocationsQuery;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class GeographyController
{
    public function __construct(private SearchLocationsQuery $locations) {}

    public function countries(SearchLocationsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $page = $this->locations->branch('country', $filters, $this->admin($request));

        return CountryResource::localizedCollection($page->withPath($request->url())->appends($filters), $request->locale());
    }

    public function country(SearchLocationsRequest $request, string $country): CountryResource
    {
        return new CountryResource($this->locations->detail('country', $country, $this->admin($request)), $request->locale());
    }

    public function regions(SearchLocationsRequest $request, string $country): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $page = $this->locations->branch('region', $filters, $this->admin($request), countryKey: $country);

        return RegionResource::localizedCollection($page->withPath($request->url())->appends($filters), $request->locale());
    }

    public function region(SearchLocationsRequest $request, int $region): RegionResource
    {
        return new RegionResource($this->locations->detail('region', $region, $this->admin($request)), $request->locale());
    }

    public function regionCities(SearchCitiesRequest $request, int $region): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $page = $this->locations->branch('city', $filters, $this->admin($request), regionId: $region);

        return CityResource::localizedCollection($page->withPath($request->url())->appends($filters), $request->locale());
    }

    public function countryCities(SearchCitiesRequest $request, string $country): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $page = $this->locations->branch('city', $filters, $this->admin($request), countryKey: $country);

        return CityResource::localizedCollection($page->withPath($request->url())->appends($filters), $request->locale());
    }

    public function city(SearchLocationsRequest $request, int $city): CityResource
    {
        return new CityResource($this->locations->detail('city', $city, $this->admin($request)), $request->locale());
    }

    public function search(SearchLocationsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $page = $this->locations->search($filters, $this->admin($request))->appends($filters);

        return LocationSearchResource::localizedCollection($page, $request->locale());
    }

    private function admin(SearchLocationsRequest $request): bool
    {
        return $request->routeIs('audience.admin.geography.*');
    }
}
