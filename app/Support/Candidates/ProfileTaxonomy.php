<?php

namespace App\Support\Candidates;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

final class ProfileTaxonomy
{
    public static function reference(string $kind, ?string $code): ?object
    {
        if ($code === null) {
            return null;
        }

        return DB::table('reference_entries')->where(['kind' => $kind, 'active' => true])
            ->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])->first(['id', 'code', 'name', 'parent_id']);
    }

    public static function activeNative(string $table, string $kind): Exists
    {
        return Rule::exists($table, 'id')->where(fn ($query) => $query->whereNotExists(
            fn ($inactive) => $inactive->selectRaw('1')->from('reference_entries')
                ->whereColumn('native_id', $table.'.id')->where('kind', $kind)->where('active', false),
        ));
    }

    public static function withLocation(array $data, array $changed, array $stored = []): array
    {
        if (array_intersect(['country_code', 'region_id', 'city_id'], array_keys($changed)) === []) {
            return $data;
        }

        if (array_key_exists('country_code', $changed) && strcasecmp((string) $changed['country_code'], (string) ($stored['country_code'] ?? '')) !== 0) {
            foreach (['region_id', 'city_id'] as $field) {
                if (! array_key_exists($field, $changed)) {
                    $data[$field] = null;
                }
            }
        } elseif (array_key_exists('region_id', $changed) && (int) $changed['region_id'] !== (int) ($stored['region_id'] ?? 0) && ! array_key_exists('city_id', $changed)) {
            $data['city_id'] = null;
        }

        $code = $data['country_code'] ?? null;
        $regionId = $data['region_id'] ?? null;
        $cityId = $data['city_id'] ?? null;
        $country = self::reference('countries', $code);
        if (! $country && ($code !== null || $regionId !== null || $cityId !== null)) {
            throw ValidationException::withMessages(['country_code' => 'Choose an active country.']);
        }

        $region = $regionId === null ? null : DB::table('reference_entries')
            ->where(['id' => $regionId, 'kind' => 'regions', 'active' => true, 'parent_id' => $country->id])->first();
        if ($regionId !== null && ! $region) {
            throw ValidationException::withMessages(['region_id' => 'Choose a region in the selected country.']);
        }

        $city = $cityId === null ? null : DB::table('reference_entries')
            ->where(['id' => $cityId, 'kind' => 'cities', 'active' => true, 'parent_id' => $region?->id ?? $country->id])->first();
        if ($cityId !== null && ! $city) {
            throw ValidationException::withMessages(['city_id' => 'Choose a city in the selected country or region.']);
        }

        return [
            ...$data, 'country_code' => $country?->code, 'country' => $country?->name,
            'region_id' => $region?->id, 'region' => $region?->name, 'city_id' => $city?->id, 'city' => $city?->name,
        ];
    }
}
