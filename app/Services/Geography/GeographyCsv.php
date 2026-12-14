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
            $query = $model::query()->select(['id', 'name', 'native_name', 'is_active']);
            if ($kind === 'country') {
                $query->addSelect('code');
            } else {
                $query->addSelect(['country_id', 'type', 'source', 'external_id'])->with('country:id,code');
                if ($kind === 'region') {
                    $query->addSelect('code');
                } else {
                    $query->addSelect('region_id')->with('region:id,code');
                }
            }
            if ($country !== null) {
                $query->where($kind === 'country' ? 'id' : 'country_id', $country->getKey());
            }
            foreach ($query->lazyById(1000) as $place) {
                // Only plain scalar fields are exported. Avoid resolving casts for every column of every row.
                $fields = $place->getAttributes();
                $row = [
                    $kind, $fields['id'], $kind === 'country' ? $fields['code'] : $place->getRelation('country')->code,
                    $kind === 'region' ? $fields['code'] : ($kind === 'city' ? $place->getRelation('region')?->code : null),
                    $fields['name'], $fields['native_name'], $fields['type'] ?? null, (int) $fields['is_active'],
                    $fields['source'] ?? null, $fields['external_id'] ?? null,
                ];
                fputcsv($file, array_map(fn ($value) => is_string($value) && preg_match('/^[\s]*[=+@-]/u', $value)
                    ? "'".$value : $value, $row), escape: '');
            }
        }
    }
}
