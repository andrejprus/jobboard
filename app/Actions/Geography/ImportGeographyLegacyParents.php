<?php

namespace App\Actions\Geography;

use App\Support\Geography\GeographyNames;
use App\Support\Geography\ImportGeographyAttributes;
use App\Services\Geography\ImportGeographyDataset;

use Illuminate\Support\Collection;
use RuntimeException;

final class ImportGeographyLegacyParents
{
    /** @return array<int, array> Official region records keyed by legacy settlement ID */
    public function resolve(string $country, Collection $cities): array
    {
        $dataset = new ImportGeographyDataset(null);
        if (! isset($dataset->countries()[$country])) {
            throw new RuntimeException(__('runtime.geography.missing_legacy_regions', ['country' => $country]));
        }

        $names = $cities->groupBy(fn (object $city): string => GeographyNames::normalize($city->name));
        $matches = [];
        $alternateMatches = [];
        foreach ($dataset->cities($country) as $row) {
            if (($row['country_code'] ?? null) !== $country || ! array_key_exists('region_code', $row)) {
                throw new RuntimeException(__('runtime.geography.invalid_legacy_settlement', ['country' => $country]));
            }

            $region = $row['region_code'];
            if ($region === null) {
                continue;
            }

            $name = GeographyNames::normalize(ImportGeographyAttributes::text($row, 'name', 255));
            if ($names->has($name)) {
                $matches[$name][$region] = true;
            }

            foreach (ImportGeographyAttributes::alternateSearchNames($row) as $alternate) {
                if ($names->has($alternate)) {
                    $alternateMatches[$alternate][$region] = true;
                }
            }
        }

        $regions = collect($dataset->regions($country))->keyBy('code');
        $parents = [];
        foreach ($names as $name => $entries) {
            $codes = array_keys($matches[$name] ?? $alternateMatches[$name] ?? []);
            if (count($codes) !== 1 || ! $regions->has($codes[0])) {
                throw new RuntimeException(__('runtime.geography.ambiguous_legacy_settlement', ['ids' => $entries->pluck('id')->join(', '), 'country' => $country]));
            }

            foreach ($entries as $entry) {
                $parents[$entry->id] = $regions->get($codes[0]);
            }
        }

        return $parents;
    }
}
