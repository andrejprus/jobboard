<?php

namespace App\Services\CandidateProfiles;

use App\Enums\Geography\LocationKind;
use App\Filters\BooleanSearch;
use App\Models\CandidateProfiles\Profile;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Users\User;
use App\Queries\Geography\SearchLocationsQuery;
use App\Rules\ValidSalaryRange;
use App\Support\MinorUnits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkPreferences
{
    private const DEFAULTS = [
        'desired_job_title' => null,
        'desired_categories' => [],
        'desired_subcategory_codes' => [],
        'desired_profession_codes' => [],
        'preferred_industries' => [],
        'preferred_countries' => [],
        'preferred_regions' => [],
        'preferred_cities' => [],
        'search_radius' => null,
        'search_origin' => null,
        'preferred_employment_types' => [],
        'preferred_work_modes' => [],
        'preferred_contract_types' => [],
        'preferred_schedule' => null,
        'expected_salary_min' => null,
        'expected_salary_max' => null,
        'expected_salary_currency' => null,
        'expected_salary_period' => null,
        'expected_salary_tax_type' => null,
        'availability_date' => null,
        'notice_period' => null,
        'willing_to_relocate' => null,
        'willing_to_travel' => null,
        'remote_work_preference' => null,
        'job_search_status' => null,
    ];

    public const LEGACY_PERIODS = ['hour' => 'hourly', 'day' => 'daily', 'week' => 'weekly', 'month' => 'monthly', 'year' => 'yearly'];

    public function read(User $user): array
    {
        return self::resolve(Profile::query()->where('user_id', $user->id)->value('data') ?? []);
    }

    public static function resolve(array $profile): array
    {
        $legacy = (array) ($profile['preferences'] ?? []);
        $data = (array) ($profile['job_preferences'] ?? []);
        $legacyValues = [
            'desired_job_title' => array_values((array) ($legacy['desired_positions'] ?? []))[0] ?? null,
            'desired_categories' => self::integers($legacy['category_ids'] ?? []),
            'preferred_industries' => self::legacyOptions($legacy['industries'] ?? [], 'industries', 'id'),
            'preferred_countries' => array_map(strtoupper(...), self::legacyOptions($legacy['countries'] ?? [], 'countries', 'code')),
            'preferred_cities' => self::legacyOptions($legacy['cities'] ?? [], 'cities', 'id'),
            'search_radius' => is_numeric($legacy['radius_km'] ?? null) ? (int) $legacy['radius_km'] : null,
            'preferred_employment_types' => self::integers($legacy['job_type_ids'] ?? []),
            'preferred_work_modes' => self::legacyOptions($legacy['work_formats'] ?? [], 'work_formats', 'code'),
            'preferred_schedule' => $legacy['schedule'] ?? null,
            'expected_salary_min' => $legacy['minimum_salary'] ?? null,
            'expected_salary_max' => $legacy['desired_salary'] ?? null,
            'expected_salary_currency' => isset($legacy['currency']) ? strtoupper($legacy['currency']) : null,
            'expected_salary_period' => self::LEGACY_PERIODS[$legacy['salary_period'] ?? ''] ?? null,
            'availability_date' => $legacy['available_from'] ?? null,
            'willing_to_relocate' => $legacy['relocate'] ?? null,
            'willing_to_travel' => $legacy['travel'] ?? null,
        ];

        $result = array_replace(self::DEFAULTS, $legacyValues, Arr::only($data, array_keys(self::DEFAULTS)));
        $scale = MinorUnits::scale($result['expected_salary_currency']) ?? 2;
        foreach (['expected_salary_min', 'expected_salary_max'] as $field) {
            $value = $result[$field];
            $minor = MinorUnits::fromDecimal($value, $scale);
            $result[$field] = $minor === null ? MinorUnits::decimalText($value) : MinorUnits::major($minor, $scale);
        }

        return $result;
    }

    public function update(User $user, array $changes): array
    {
        return DB::transaction(function () use ($user, $changes) {
            $profile = Profile::query()->firstOrNew(['user_id' => $user->id]);
            $data = $profile->data ?? [];
            $data['job_preferences'] = array_replace((array) ($data['job_preferences'] ?? []), self::normalize($changes));
            $result = self::resolve($data);

            $errors = [];
            $salaryChanged = array_intersect(['expected_salary_min', 'expected_salary_max', 'expected_salary_currency'], array_keys($changes));
            if ($salaryChanged !== []) {
                $errors += self::salaryErrors($result);
            }
            if (array_intersect(['preferred_countries', 'preferred_regions', 'preferred_cities'], array_keys($changes))) {
                $errors += self::geographyErrors($result);
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            if ($salaryChanged !== []) {
                foreach (['expected_salary_min', 'expected_salary_max'] as $field) {
                    if (array_key_exists($field, $data['job_preferences'])) {
                        $data['job_preferences'][$field] = $result[$field];
                    }
                }
            }
            if ($changes !== []) {
                $profile->data = $data;
                $profile->save();
            }

            return $result;
        }, attempts: 3);
    }

    public function places(array $data): array
    {
        $locations = app(SearchLocationsQuery::class);

        return [
            'countries' => $data['preferred_countries'] === [] ? [] : $locations->available('country', admin: true)->whereIn('code', $data['preferred_countries'])
                ->get(['id', 'code', 'name', 'native_name', 'labels'])->keyBy('code')->map(fn ($country) => $country->only(['id', 'code', 'name', 'native_name', 'labels']))->all(),
            'regions' => $data['preferred_regions'] === [] ? [] : $locations->available('region', admin: true)->whereKey($data['preferred_regions'])
                ->get(['id', 'country_id', 'name', 'native_name', 'labels'])->keyBy('id')->map(fn ($region) => $region->only(['id', 'country_id', 'name', 'native_name', 'labels']))->all(),
            'cities' => $data['preferred_cities'] === [] ? [] : $locations->available('city', admin: true)->whereKey($data['preferred_cities'])
                ->get(['id', 'country_id', 'region_id', 'name', 'native_name', 'labels'])->keyBy('id')->map(fn ($city) => $city->only(['id', 'country_id', 'region_id', 'name', 'native_name', 'labels']))->all(),
        ];
    }

    private static function normalize(array $changes): array
    {
        foreach ($changes as $field => &$value) {
            $value = match ($field) {
                'desired_categories', 'preferred_industries', 'preferred_regions', 'preferred_cities', 'preferred_employment_types' => self::integers($value ?? []),
                'desired_subcategory_codes','desired_profession_codes','preferred_work_modes', 'preferred_contract_types' => $value ?? [],
                'preferred_countries' => array_map(strtoupper(...), $value ?? []),
                'expected_salary_currency' => $value === null ? null : strtoupper($value),
                'expected_salary_min', 'expected_salary_max' => MinorUnits::decimalText($value),
                'search_radius', 'notice_period' => $value === null ? null : (int) $value,
                'willing_to_relocate', 'willing_to_travel' => $value === null ? null : (bool) $value,
                'search_origin' => $value === null ? null : [
                    'latitude' => round((float) $value['latitude'], 3),
                    'longitude' => round((float) $value['longitude'], 3),
                ],
                default => $value,
            };
        }

        return $changes;
    }

    private static function integers(array $values): array
    {
        return array_values(array_map(intval(...), $values));
    }

    private static function legacyOptions(array $values, string $kind, string $resultField): array
    {
        if ($values === []) {
            return [];
        }

        $keys = array_unique(array_map(static fn (string $value) => mb_strtolower(trim($value)), $values));
        $location = match ($kind) {
            'countries' => LocationKind::Country,
            'cities' => LocationKind::City,
            default => null,
        };
        $catalog = app(SearchLocationsQuery::class);
        $results = match ($location) {
            LocationKind::City => self::matchLegacyOptions($catalog->available('city'), $keys, $location),
            LocationKind::Country => self::matchLegacyOptions($catalog->available('country'), $keys, $location),
            default => self::matchLegacyOptions(ReferenceEntry::query()->where(['kind' => $kind, 'active' => true]), $keys),
        };
        if ($location !== null) {
            $results->orderBy('sort_order')->orderBy('name')->orderBy('id');
        }
        if ($resultField === 'id' || $location === null) {
            return $results->pluck($resultField)->all();
        }

        return $results->get(['id', 'code'])->map(static function (Model $entry) use ($location): string {
            $code = $entry->getAttribute('code');

            return $code === null || $code === '' ? $location->value.'-'.$entry->getKey() : $code;
        })->all();
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $entries
     * @return Builder<T>
     */
    private static function matchLegacyOptions(Builder $entries, array $keys, ?LocationKind $location = null): Builder
    {
        return $entries->where(static function (Builder $matches) use ($keys, $location): void {
            foreach ($keys as $key) {
                if ($location === null || $key !== '') {
                    BooleanSearch::whereCaseInsensitiveEquals($matches, 'code', $key, 'or');
                }
                BooleanSearch::whereCaseInsensitiveEquals($matches, 'name', $key, 'or');
                if ($location !== null && preg_match('/\A'.$location->value.'-([1-9][0-9]{0,17})\z/', $key, $id) === 1) {
                    $matches->orWhere(static fn (Builder $fallback) => $fallback->whereKey((int) $id[1])
                        ->where(static fn (Builder $missing) => $missing->whereNull('code')->orWhere('code', '')));
                }
            }
        });
    }

    private static function salaryErrors(array $data): array
    {
        $errors = [];
        $currency = $data['expected_salary_currency'];
        if ($currency !== null) {
            foreach (['expected_salary_min', 'expected_salary_max'] as $field) {
                if ($data[$field] !== null && MinorUnits::of($data[$field], $currency) === null) {
                    $errors[$field] = __('validation.regex', ['attribute' => __('validation.attributes')[$field] ?? $field]);
                }
            }
        }
        if ($errors === [] && isset($data['expected_salary_min'], $data['expected_salary_max'])
            && ! ValidSalaryRange::allows($data['expected_salary_min'], $data['expected_salary_max'])) {
            $errors['expected_salary_max'] = __('career_validation.salary_order');
        }

        return $errors;
    }

    private static function geographyErrors(array $data): array
    {
        $locations = app(SearchLocationsQuery::class);
        $countries = $data['preferred_countries'] === [] ? collect() : $locations->available('country')
            ->whereIn('code', $data['preferred_countries'])->pluck('id', 'code');
        $countryIds = $countries->values()->all();
        $selectedRegions = $data['preferred_regions'] === [] ? collect() : $locations->available('region')
            ->whereKey($data['preferred_regions'])->pluck('country_id', 'id');
        $cities = $data['preferred_cities'] === [] ? collect() : $locations->available('city')
            ->whereKey($data['preferred_cities'])->get(['id', 'region_id', 'country_id'])->keyBy('id');

        $regionsByCountry = $selectedRegions->groupBy(fn ($country) => $country, preserveKeys: true);
        $errors = [];
        foreach ($data['preferred_countries'] as $index => $country) {
            if (! $countries->has($country)) {
                $errors["preferred_countries.{$index}"] = __('geography.invalid_country');
            }
        }
        foreach ($data['preferred_regions'] as $index => $region) {
            $country = $selectedRegions[$region] ?? null;
            if ($country === null || ($countryIds !== [] && ! in_array($country, $countryIds, true))) {
                $errors["preferred_regions.{$index}"] = __('geography.invalid_region');
            }
        }

        foreach ($data['preferred_cities'] as $index => $city) {
            $record = $cities[$city] ?? null;
            $country = $record?->country_id;
            $regionsForCountry = $regionsByCountry[$country] ?? null;
            if ($country === null || ($countryIds !== [] && ! in_array($country, $countryIds, true))
                || ($regionsForCountry !== null && ! $regionsForCountry->has($record->region_id))) {
                $errors["preferred_cities.{$index}"] = __('geography.invalid_city');
            }
        }

        return $errors;
    }
}
