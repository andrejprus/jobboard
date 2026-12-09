<?php

namespace App\Support\Geography;

use Illuminate\Support\Collection;
use RuntimeException;

final class ImportGeographyLegacyParents
{
    /** @return array<int, array> Official region records keyed by legacy settlement ID */
    public function resolve(string $country, Collection $cities): array
    {
        $dataset = new ImportGeographyDataset(null);
        if (! isset($dataset->countries()[$country])) {
            throw new RuntimeException("No authoritative regional data for legacy settlements in {$country}.");
        }

        $names = $cities->groupBy(fn (object $city): string => GeographyNames::normalize($city->name));
        $matches = [];
        foreach ($dataset->cities($country) as $row) {
            $name = GeographyNames::normalize($row['name']);
            if ($names->has($name) && $row['region_code'] !== null) {
                $matches[$name][$row['region_code']] = true;
            }
        }

        $regions = collect($dataset->regions($country))->keyBy('code');
        $parents = [];
        foreach ($names as $name => $entries) {
            $codes = array_keys($matches[$name] ?? []);
            if (count($codes) !== 1 || ! $regions->has($codes[0])) {
                throw new RuntimeException("Cannot assign legacy settlements {$entries->pluck('id')->join(', ')} to a unique region in {$country}.");
            }

            foreach ($entries as $entry) {
                $parents[$entry->id] = $regions->get($codes[0]);
            }
        }

        return $parents;
    }
}
