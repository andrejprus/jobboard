<?php

namespace App\Services\Geography;

use App\Models\Companies\CompanyProfile;
use App\Rules\Geography\ValidLocationHierarchy;
use Illuminate\Validation\ValidationException;

final class CompanyLocation
{
    public static function merge(CompanyProfile $profile, array $fields): array
    {
        if (array_key_exists('office_latitude', $fields) || array_key_exists('office_longitude', $fields)) {
            $coordinates = array_replace($profile->only(['office_latitude', 'office_longitude']), $fields);
            if (isset($coordinates['office_latitude']) xor isset($coordinates['office_longitude'])) {
                $missing = isset($coordinates['office_latitude']) ? 'office_longitude' : 'office_latitude';
                throw ValidationException::withMessages([$missing => __('jobboard_validation.coordinate_pair')]);
            }
        }

        $keys = ['country_code', 'region_id', 'city_id'];
        if (! array_intersect($keys, array_keys($fields))) {
            if (array_key_exists('country', $fields) && $fields['country'] !== $profile->country) {
                return [...$fields, 'country_code' => null, 'region_id' => null, 'city_id' => null];
            }

            return $fields;
        }

        $code = array_key_exists('country_code', $fields) ? $fields['country_code'] : $profile->country_code;
        $changedCountry = strcasecmp((string) $code, (string) $profile->country_code) !== 0;
        $regionId = array_key_exists('region_id', $fields) ? $fields['region_id'] : ($changedCountry ? null : $profile->region_id);
        $changedRegion = (int) $regionId !== (int) $profile->region_id;
        $cityId = array_key_exists('city_id', $fields) ? $fields['city_id'] : ($changedCountry || $changedRegion ? null : $profile->city_id);
        $location = ValidLocationHierarchy::check($code, $regionId, $cityId);
        if ($location['errors'] !== []) {
            $errors = $location['errors'];
            if (isset($errors['country'])) {
                $errors['country_code'] = $errors['country'];
                unset($errors['country']);
            }
            throw ValidationException::withMessages($errors);
        }

        return [
            ...$fields,
            'country' => $location['country']?->name,
            'country_code' => $location['country']?->code,
            'region_id' => $location['region']?->id,
            'city_id' => $location['city']?->id,
        ];
    }
}
