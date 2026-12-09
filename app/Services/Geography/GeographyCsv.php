<?php

namespace App\Services\Geography;

use App\Models\Geography\Country;
use App\Queries\Geography\SearchLocationsQuery;

final class GeographyCsv
{
    /** @param resource $file */
    public function write($file, ?Country $country): void
    {
        fputcsv($file, ['kind', 'id', 'country_code', 'region_code', 'name', 'native_name', 'type', 'is_active', 'source', 'external_id'], escape: '');
        foreach (SearchLocationsQuery::MODELS as $kind => $model) {
            $query = $model::query();
            if ($kind !== 'country') {
                $query->with('country');
            }
            if ($kind === 'city') {
                $query->with('region');
            }
            if ($country !== null) {
                $query->where($kind === 'country' ? 'id' : 'country_id', $country->id);
            }
            foreach ($query->lazyById(500) as $place) {
                $row = [
                    $kind, $place->id, $kind === 'country' ? $place->code : $place->country->code,
                    $kind === 'region' ? $place->code : ($kind === 'city' ? $place->region?->code : null),
                    $place->name, $place->native_name, $place->type, (int) $place->is_active, $place->source, $place->external_id,
                ];
                fputcsv($file, array_map(fn ($value) => is_string($value) && preg_match('/^[\s]*[=+@-]/u', $value)
                    ? "'".$value : $value, $row), escape: '');
            }
        }
    }
}
