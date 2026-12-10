<?php

namespace App\Filters\Geography;

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Rules\Fields;
use App\Rules\Geography\ValidLocationHierarchy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class LocationFilters
{
    public static function rules(): array
    {
        return [
            'country_code' => Fields::countryCode()->nullable(),
            'region_id' => Fields::id()->nullable(),
            'city_id' => Fields::id()->nullable(),
        ];
    }

    public static function resolve(array $filters, bool $fail = true): array
    {
        $place = ValidLocationHierarchy::check($filters['country_code'] ?? null, $filters['region_id'] ?? null, $filters['city_id'] ?? null);
        if ($fail && $place['errors'] !== []) {
            $errors = $place['errors'];
            if (isset($errors['country'])) {
                $errors['country_code'] = $errors['country'];
                unset($errors['country']);
            }
            throw ValidationException::withMessages($errors);
        }

        return $place;
    }

    public static function jobs(Builder $query, array $filters, bool $fail = false): Builder
    {
        $place = self::resolve($filters, fail: $fail);
        if ($place['errors'] !== []) {
            return $query->whereRaw('1 = 0');
        }

        return self::jobsAt($query, $place);
    }

    public static function jobsAt(Builder $query, array $place): Builder
    {
        ['country' => $country, 'region' => $region, 'city' => $city] = $place;
        if ($country === null) {
            return $query;
        }

        return $query->where(function (Builder $matches) use ($country, $region, $city): void {
            $matches->whereHas('jobFormDetails', fn (Builder $form) => $form
                ->where('data->location->country', $country->code)
                ->when($region !== null, fn (Builder $location) => $location->whereIn('data->location->region_id', [$region->id, (string) $region->id]))
                ->when($city !== null, fn (Builder $location) => $location->whereIn('data->location->city_id', [$city->id, (string) $city->id])));

            // Legacy jobs only have display names. An unscoped or ambiguous city text is insufficient for a regional match.
            if ($region === null || $city !== null) {
                $matches->orWhere(fn (Builder $legacy) => self::legacyJobs($legacy, $country)
                    ->when($region !== null, fn (Builder $location) => $location->whereNotExists(self::duplicateCity($city)))
                    ->when($city !== null, fn (Builder $location) => $location->where('job_listings.city', $city->name)));
            }
        });
    }

    public static function legacyJobs(Builder $query, Country $country): Builder
    {
        return $query->whereDoesntHave('jobFormDetails', fn (Builder $form) => $form->whereNotNull('data->location->country'))
            ->whereIn('job_listings.country', [$country->code, $country->name, $country->native_name]);
    }

    public static function candidates(Builder $query, array $place): Builder
    {
        ['country' => $country, 'region' => $region, 'city' => $city] = $place;
        if ($country === null) {
            return $query;
        }

        return $query->whereHas('careerProfile', function (Builder $profile) use ($country, $region, $city): void {
            $profile->where(function (Builder $matches) use ($country, $region, $city): void {
                $matches->where(fn (Builder $record) => $record
                    ->whereIn('data->country_code', [$country->code, strtolower($country->code)])
                    ->when($region !== null, fn (Builder $location) => $location->where('data->region_id', $region->id))
                    ->when($city !== null, fn (Builder $location) => $location->where('data->city_id', $city->id)));

                if ($region === null || $city !== null) {
                    $matches->orWhere(fn (Builder $legacy) => $legacy
                        ->whereNull('data->country_code')
                        ->whereIn('data->country', [$country->code, $country->name, $country->native_name])
                        ->when($region !== null, fn (Builder $location) => $location->whereNotExists(self::duplicateCity($city)))
                        ->when($city !== null, fn (Builder $location) => $location->where('data->city', $city->name)));
                }
            });
        });
    }

    private static function duplicateCity(City $city): Builder
    {
        return City::query()->selectRaw('1')->where('country_id', $city->country_id)
            ->where('search_name', $city->search_name)->whereKeyNot($city->id);
    }
}
