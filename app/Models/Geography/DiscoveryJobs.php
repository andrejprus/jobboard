<?php

namespace App\Models\Geography;

use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * An association that resolves a listing's structured address or its historical text address.
 *
 * @template TLocation of Country|City
 *
 * @extends Relation<JobListing, TLocation, Collection<int, JobListing>>
 */
final class DiscoveryJobs extends Relation
{
    /** @param TLocation $location */
    public function __construct(Country|City $location, private readonly bool $regional = false)
    {
        parent::__construct(JobListing::query(), $location);
    }

    public function addConstraints(): void
    {
        if (self::$constraints) {
            $this->query->whereExists($this->matchingLocations($this->parent->getKey()));
        }
    }

    public function addEagerConstraints(array $models): void
    {
        if ($models === []) {
            $this->eagerKeysWereEmpty = true;

            return;
        }

        $this->query->select($this->related->qualifyColumn('*'));
        $this->query->where(function (Builder $listings) use ($models): void {
            foreach ($models as $location) {
                $listings->orWhereExists($this->matchingLocations($location->getKey()));
            }
        });
        foreach ($models as $location) {
            $this->query->addSelect([$this->matchColumn($location) => $this->matchingLocations($location->getKey())]);
        }
    }

    public function initRelation(array $models, $relation): array
    {
        foreach ($models as $location) {
            $location->setRelation($relation, $this->related->newCollection());
        }

        return $models;
    }

    public function match(array $models, Collection $results, $relation): array
    {
        foreach ($models as $location) {
            $column = $this->matchColumn($location);
            $location->setRelation($relation, $results->filter(fn (JobListing $job) => $job->getAttribute($column) !== null)->values());
            $results->each(fn (JobListing $job) => $job->makeHidden($column));
        }

        return $models;
    }

    public function getResults(): Collection
    {
        return $this->query->get();
    }

    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*']): Builder
    {
        return $query->select($columns)->where(fn (Builder $scope) => $this->matchLocation($scope));
    }

    private function matchColumn(Country|City $location): string
    {
        return 'discovery_location_'.$location->getKey();
    }

    /** @return Builder<Country>|Builder<City> */
    private function matchingLocations(int|string|null $id): Builder
    {
        return $this->parent->newQuery()->whereKey($id ?? [])->select($this->parent->getQualifiedKeyName())
            ->where(fn (Builder $scope) => $this->matchLocation($scope));
    }

    private function matchLocation(Builder $scope): void
    {
        $place = $this->parent;
        $details = new JobFormDetails;
        $form = $details->newQuery()->select('job_id')
            ->whereColumn('job_id', $this->related->getQualifiedKeyName());
        $formCountry = $details->qualifyColumn('data->location->country');
        $hasCountry = (clone $form)->whereNotNull('data->location->country');

        if ($place instanceof Country) {
            $scope->whereExists($form->whereColumn('data->location->country', $place->qualifyColumn('code')))
                ->orWhere(fn (Builder $legacy) => $this->matchLegacyCountry($legacy, $place)->whereNotExists($hasCountry));

            return;
        }

        $country = new Country;
        $cityCountry = $country->newQuery()->select($country->getQualifiedKeyName())
            ->whereColumn($country->getQualifiedKeyName(), $place->qualifyColumn('country_id'));
        $structuredCountry = (clone $cityCountry)->whereColumn('code', $formCountry);
        $legacyCountry = $this->matchLegacyCountry(clone $cityCountry, $country);
        $legacy = (clone $legacyCountry)->whereNotExists($hasCountry);
        $unambiguous = City::query()->select('id')->whereColumn('name', $this->related->qualifyColumn('city'))
            ->whereIn('country_id', $legacyCountry)->withoutDiscoveryNamesakes();

        $scope->whereExists($form->whereColumn('data->location->city_id', $place->getQualifiedKeyName())
            ->when($this->regional,
                fn (Builder $location) => $location->whereColumn('data->location->region_id', $place->qualifyColumn('region_id'))
                    ->whereExists($structuredCountry),
                fn (Builder $location) => $location->where(fn (Builder $address) => $address
                    ->whereExists($structuredCountry)->orWhereExists($legacy))))
            ->orWhere(fn (Builder $address) => $address->whereColumn($this->related->qualifyColumn('city'), $place->qualifyColumn('name'))
                ->whereExists($legacy)->where(fn (Builder $city) => $city->whereNull($place->qualifyColumn('region_id'))
                ->orWhereIn($place->getQualifiedKeyName(), $unambiguous)));
    }

    /** @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function matchLegacyCountry(Builder $query, Country $country): Builder
    {
        $name = $this->related->qualifyColumn('country');

        return $query->where(fn (Builder $names) => $names->whereColumn($name, $country->qualifyColumn('code'))
            ->orWhereColumn($name, $country->qualifyColumn('name'))
            ->orWhereColumn($name, $country->qualifyColumn('native_name')));
    }
}
