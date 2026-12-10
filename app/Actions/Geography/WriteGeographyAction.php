<?php

namespace App\Actions\Geography;

use App\Queries\Geography\SearchLocationsQuery;
use App\Rules\Geography\ValidCountryCode;
use App\Rules\Geography\ValidLocationHierarchy;
use App\Services\Audit\AuditLogger;
use App\Support\Geography\GeographyNames;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class WriteGeographyAction
{
    public function __construct(private SearchLocationsQuery $locations, private AuditLogger $audit) {}

    public function run(string $kind, ?int $id, array $data): Model
    {
        $model = SearchLocationsQuery::MODELS[$kind];

        $saved = DB::transaction(function () use ($model, $kind, $id, $data) {
            $record = $id === null ? new $model : $model::query()->findOrFail($id);
            $this->checkParents($kind, $record, $data);
            $data['native_name'] = $data['native_name'] ?? $record->native_name ?? $data['name'] ?? $record->name;
            $record->forceFill($data);
            $record->slug = Str::slug($record->native_name) ?: ($record->code ?? Str::uuid()->toString());
            $record->search_name = GeographyNames::normalize($record->native_name);
            $record->search_aliases = GeographyNames::aliases([
                $record->name, $record->native_name, ...array_values($record->labels ?? []), ...($record->alternate_names ?? []),
            ]);
            $record->save();
            $this->audit->record($id === null ? 'geography.created' : 'geography.updated', $record, [
                'kind' => $kind, 'fields' => array_keys($data),
            ]);

            return $record;
        }, attempts: 3);

        GeographyNames::invalidateCache();

        return $this->locations->detail($kind, $saved->getKey(), true);
    }

    /** @param array<string, mixed> $labels */
    public function publishNameTranslations(string $kind, int $id, array $labels): void
    {
        $model = SearchLocationsQuery::MODELS[$kind];
        $record = $model::query()->lockForUpdate()->findOrFail($id);
        $record->forceFill([
            'labels' => $labels,
            'search_aliases' => GeographyNames::aliases([
                $record->name, $record->native_name, ...array_values(array_filter($labels, is_string(...))), ...($record->alternate_names ?? []),
            ]),
        ])->save();
        DB::afterCommit(GeographyNames::invalidateCache(...));
    }

    private function checkParents(string $kind, Model $record, array $data): void
    {
        if ($kind === 'country') {
            if (isset($data['code_alpha3']) && ! ValidCountryCode::matchesAlpha3($record->code ?? $data['code'], $data['code_alpha3'])) {
                throw ValidationException::withMessages(['code_alpha3' => __('jobboard_validation.country_code')]);
            }
            if (array_key_exists('allows_direct_cities', $data) && $record->exists) {
                if ($data['allows_direct_cities'] && $record->regions()->exists()) {
                    throw ValidationException::withMessages(['allows_direct_cities' => __('geography.direct_cities_conflict')]);
                }
                if (! $data['allows_direct_cities'] && $record->directCities()->exists()) {
                    throw ValidationException::withMessages(['allows_direct_cities' => __('geography.direct_cities_in_use')]);
                }
            }

            return;
        }

        foreach (['country_id', 'region_id'] as $field) {
            if ($record->exists && array_key_exists($field, $data)
                && ($data[$field] === null ? null : (int) $data[$field]) !== $record->$field) {
                throw ValidationException::withMessages([$field => __('geography.protected_parent')]);
            }
        }

        if ($record->exists) {
            return;
        }

        $region = isset($data['region_id']) ? (int) $data['region_id'] : null;
        $result = ValidLocationHierarchy::check((int) $data['country_id'], $region, null);
        $errors = $result['errors'];
        if (isset($errors['country'])) {
            $errors['country_id'] = $errors['country'];
            unset($errors['country']);
        }

        $country = $result['country'];
        if ($country !== null && $kind === 'city' && $region === null && ! $country->allows_direct_cities) {
            $errors['region_id'] = __('geography.region_required');
        }
        if ($country !== null && $kind === 'region') {
            if ($country->allows_direct_cities) {
                $errors['country_id'] = __('geography.direct_cities_conflict');
            } elseif ($country->regions()->where('code', $data['code'])->exists()) {
                $errors['code'] = __('validation.unique', ['attribute' => __('validation.attributes.code')]);
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
