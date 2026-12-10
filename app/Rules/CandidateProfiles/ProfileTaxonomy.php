<?php

namespace App\Rules\CandidateProfiles;

use App\Models\Geography\City;
use App\Rules\BatchedIds;
use App\Rules\Geography\ValidLocationHierarchy;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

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
        return Rule::exists($table, 'id')->where(fn (Builder $query) => self::excludeInactive($query, $table, $kind));
    }

    /**
     * @param  array<string, array{string, string}>  $catalogs
     * @return array<string, string>
     */
    public static function referenceErrors(array $data, array $catalogs, array $stored, Validator $validator): array
    {
        $pending = [];
        foreach ($catalogs as $field => [$kind, $column]) {
            if ($validator->errors()->has($field)) {
                continue;
            }
            $current = $data[$field] ?? null;
            $normalize = $kind === 'language_levels' ? strtolower(...) : strval(...);
            $previous = array_map($normalize, (array) ($stored[$field] ?? []));
            foreach ((array) $current as $index => $value) {
                $attribute = is_array($current) ? $field.'.'.$index : $field;
                if ($validator->errors()->has($attribute)) {
                    continue;
                }
                $key = $normalize($value);
                if (! in_array($key, $previous, true)) {
                    $pending[$kind][$column][$attribute] = $key;
                }
            }
        }

        $errors = [];
        foreach ($pending as $kind => $columns) {
            foreach ($columns as $column => $values) {
                $entries = ReferenceCatalog::excludeInactiveAncestors(DB::table('reference_entries'), $kind);
                $available = $entries->where(['kind' => $kind, 'active' => true])
                    ->whereIn($column, array_values($values))->pluck($column)->map(strval(...))->all();
                foreach ($values as $attribute => $value) {
                    if (! in_array($value, $available, true)) {
                        $errors[$attribute] = __('validation.exists', ['attribute' => $validator->getDisplayableAttribute($attribute)]);
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, array{string, string}>  $catalogs
     * @return array<string, string>
     */
    public static function catalogErrors(array $data, array $catalogs, ?Validator $validator = null, array $stored = []): array
    {
        $errors = [];
        foreach ($catalogs as $field => [$table, $kind]) {
            $ids = Arr::get($data, $field, []);
            if (! is_array($ids) || $validator?->errors()->has($field)) {
                continue;
            }
            if ($validator !== null && $validator->errors()->has($field.'.*')) {
                $ids = array_filter(
                    $ids,
                    fn (int|string $index) => ! $validator->errors()->has($field.'.'.$index),
                    ARRAY_FILTER_USE_KEY,
                );
            }
            $ids = array_diff($ids, $stored[$field] ?? []);

            $scope = self::excludeInactive(DB::table($table), $table, $kind);
            foreach (BatchedIds::missing($ids, $scope) as $index) {
                $attribute = $field.'.'.$index;
                $errors[$attribute] = __('validation.exists', [
                    'attribute' => $validator?->getDisplayableAttribute($attribute) ?? str_replace('_', ' ', $attribute),
                ]);
            }
        }

        return $errors;
    }

    private static function excludeInactive(Builder $query, string $table, string $kind): Builder
    {
        return $query->whereNotExists(
            fn (Builder $inactive) => $inactive->selectRaw('1')->from('reference_entries')
                ->whereColumn('native_id', $table.'.id')->where('kind', $kind)->where('active', false),
        );
    }

    public static function withLocation(array $data, array $changed, array $stored = [], bool $inferRegion = false): array
    {
        if ($inferRegion && isset($changed['city_id']) && ! array_key_exists('region_id', $changed)) {
            $region = City::query()->whereKey((int) $changed['city_id'])->value('region_id');
            $data['region_id'] = $changed['region_id'] = $region;
        }

        $samePlace = ! empty($stored['country_code'])
            && strcasecmp((string) ($data['country_code'] ?? ''), $stored['country_code']) === 0
            && (int) ($data['region_id'] ?? 0) === (int) ($stored['region_id'] ?? 0)
            && (int) ($data['city_id'] ?? 0) === (int) ($stored['city_id'] ?? 0);
        if ($samePlace) {
            // Keep historical geography when a client resubmits the same IDs or edits only their display labels.
            return array_replace($data, Arr::only($stored, ['country_code', 'region_id', 'city_id', 'country', 'region', 'city']));
        }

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
        ['country' => $country, 'region' => $region, 'city' => $city, 'errors' => $errors] =
            ValidLocationHierarchy::check($code, $regionId, $cityId);
        if ($errors !== []) {
            if (isset($errors['country'])) {
                $errors['country_code'] = $errors['country'];
                unset($errors['country']);
            }
            throw ValidationException::withMessages($errors);
        }

        return [
            ...$data, 'country_code' => $country?->code, 'country' => $country?->name,
            'region_id' => $region?->id, 'region' => $region?->name, 'city_id' => $city?->id, 'city' => $city?->name,
        ];
    }
}
