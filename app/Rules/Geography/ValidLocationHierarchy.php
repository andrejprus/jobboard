<?php

namespace App\Rules\Geography;

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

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
        $country = $countryKey === null || $countryKey === '' ? null : Country::query()
            ->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->when(is_int($countryKey), fn ($query) => $query->whereKey($countryKey),
                fn ($query) => $query->where('code', strtoupper(trim($countryKey))))
            ->first();
        $region = null;
        $city = null;
        $errors = [];

        if ($country === null && (($countryKey !== null && $countryKey !== '') || $regionId !== null || $cityId !== null)) {
            $errors['country'] = __('geography.invalid_country');
        }

        if ($country !== null && $regionId !== null) {
            $region = Region::query()->where('country_id', $country->id)->whereKey((int) $regionId)
                ->when($activeOnly, fn ($query) => $query->where('is_active', true))->first();
            if ($region === null) {
                $errors['region_id'] = __('geography.invalid_region');
            }
        }

        if ($country !== null && $cityId !== null) {
            if ($region !== null || ($regionId === null && $country->allows_direct_cities)) {
                $city = City::query()->whereKey((int) $cityId)->where('country_id', $country->id)
                    ->where('region_id', $region?->id)
                    ->when($activeOnly, fn ($query) => $query->where('is_active', true))->first();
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
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'population' => ['nullable', 'integer', 'min:0'],
            'timezone' => ['nullable', 'timezone:all'],
        ];
    }
}
