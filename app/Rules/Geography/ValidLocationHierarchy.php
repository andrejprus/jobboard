<?php

namespace App\Rules\Geography;

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use SanderMuller\FluentValidation\FluentRule;

final class ValidLocationHierarchy implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            $fail(__('geography.invalid_location'));

            return;
        }

        $country = $value['country_id'] ?? $value['country_code'] ?? $value['country'] ?? null;
        $region = $value['region_id'] ?? null;
        $city = $value['city_id'] ?? null;
        foreach ([$country, $region, $city] as $part) {
            if ($part !== null && ! is_int($part) && ! is_string($part)) {
                $fail(__('geography.invalid_location'));

                return;
            }
        }

        $result = self::check($country, $region, $city);
        foreach ($result['errors'] as $message) {
            $fail($message);
        }
    }

    /**
     * Resolve IDs and verify active ancestors. Numeric country keys are internal IDs.
     *
     * @return array{country: ?Country, region: ?Region, city: ?City, errors: array<string, string>}
     */
    public static function check(
        int|string|null $countryKey,
        int|string|null $regionId,
        int|string|null $cityId,
        bool $activeOnly = true,
    ): array {
        return self::resolve(
            $countryKey,
            $regionId,
            $cityId,
            fn ($key) => Country::query()->when($activeOnly, fn ($query) => $query->where('is_active', true))
                ->when(is_int($key), fn ($query) => $query->whereKey($key),
                    fn ($query) => $query->where('code', strtoupper(trim($key))))->first(),
            fn ($country, $id) => Region::query()->where('country_id', $country->id)->whereKey($id)
                ->when($activeOnly, fn ($query) => $query->where('is_active', true))->first(),
            fn ($country, $region, $id) => City::query()->whereKey($id)->where('country_id', $country->id)
                ->where('region_id', $region?->id)->when($activeOnly, fn ($query) => $query->where('is_active', true))->first(),
        );
    }

    /**
     * Resolve the saved filters of one candidate using at most one query per geographic level.
     *
     * @param  array<int, array>  $filters
     */
    public static function checkSearches(array $filters): array
    {
        $keys = array_column($filters, 'country_code');
        $codes = array_map(fn (string $code) => strtoupper(trim($code)), array_filter($keys, is_string(...)));
        $ids = array_filter($keys, is_int(...));
        $countries = ($codes === [] && $ids === []) ? collect() : Country::query()->where('is_active', true)
            ->where(fn ($query) => $query->whereIn('code', array_unique($codes))->orWhereIn('id', array_unique($ids)))
            ->get(['id', 'code', 'name', 'native_name', 'labels', 'allows_direct_cities']);
        $byCode = $countries->keyBy('code');
        $byId = $countries->keyBy('id');
        $regionIds = array_filter(array_column($filters, 'region_id'), is_numeric(...));
        $regions = $regionIds === [] ? collect() : Region::query()->where('is_active', true)
            ->whereKey(array_unique($regionIds))->get(['id', 'country_id', 'name', 'labels'])->keyBy('id');
        $cityIds = array_filter(array_column($filters, 'city_id'), is_numeric(...));
        $cities = $cityIds === [] ? collect() : City::query()->where('is_active', true)
            ->whereKey(array_unique($cityIds))->get(['id', 'country_id', 'region_id', 'name', 'labels', 'search_name', 'latitude', 'longitude'])->keyBy('id');

        return array_map(static fn (array $filter) => self::resolve(
            $filter['country_code'] ?? null,
            $filter['region_id'] ?? null,
            $filter['city_id'] ?? null,
            fn ($key) => is_int($key) ? $byId->get($key) : $byCode->get(strtoupper(trim($key))),
            fn ($country, $id) => (int) $regions->get($id)?->country_id === $country->id ? $regions->get($id) : null,
            function ($country, $region, $id) use ($cities) {
                $city = $cities->get($id);

                return $city !== null && (int) $city->country_id === $country->id
                    && ($city->region_id === null ? null : (int) $city->region_id) === $region?->id ? $city : null;
            },
        ), $filters);
    }

    private static function resolve(
        int|string|null $countryKey,
        int|string|null $regionId,
        int|string|null $cityId,
        Closure $findCountry,
        Closure $findRegion,
        Closure $findCity,
    ): array {
        $country = $countryKey === null || $countryKey === '' ? null : $findCountry($countryKey);
        $region = null;
        $city = null;
        $errors = [];

        if ($country === null && (($countryKey !== null && $countryKey !== '') || $regionId !== null || $cityId !== null)) {
            $errors['country'] = __('geography.invalid_country');
        }

        if ($country !== null && $regionId !== null) {
            $region = $findRegion($country, (int) $regionId);
            if ($region === null) {
                $errors['region_id'] = __('geography.invalid_region');
            }
        }

        if ($country !== null && $cityId !== null) {
            if ($region !== null || ($regionId === null && $country->allows_direct_cities)) {
                $city = $findCity($country, $region, (int) $cityId);
            }
            if ($city === null) {
                $errors['city_id'] = __('geography.invalid_city');
            }
        }

        return compact('country', 'region', 'city', 'errors');
    }

    public static function metadataRules(): array
    {
        return [
            'latitude' => FluentRule::numeric()->nullable()->between(-90, 90),
            'longitude' => FluentRule::numeric()->nullable()->between(-180, 180),
            'population' => FluentRule::integer()->nullable()->min(0),
            'timezone' => ['nullable', 'timezone:all'],
        ];
    }
}
