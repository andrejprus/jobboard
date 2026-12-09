<?php

namespace App\Rules;

use App\Models\City;
use App\Models\Country;
use App\Models\Region;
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

        $result = self::check($value['country_id'] ?? $value['country_code'] ?? $value['country'] ?? null,
            $value['region_id'] ?? null, $value['city_id'] ?? null);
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
            $region = $country->regions()->whereKey((int) $regionId)
                ->when($activeOnly, fn ($query) => $query->where('is_active', true))->first();
            if ($region === null) {
                $errors['region_id'] = __('geography.invalid_region');
            }
        }

        if ($country !== null && $cityId !== null) {
            $cities = $region?->cities();
            if ($regionId === null && $country->allows_direct_cities) {
                $cities = $country->directCities();
            }
            $city = $cities?->whereKey((int) $cityId)
                ->when($activeOnly, fn ($query) => $query->where('is_active', true))->first();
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
