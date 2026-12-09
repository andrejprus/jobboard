<?php

namespace App\Actions\Geography;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ImportGeographyCorrections
{
    public static function city(int $city, ?int $region): void
    {
        // Old forms stored geography IDs inside JSON. Keep the saved parent in step with the city.
        foreach ([
            ['job_form_details', 'location->'],
            ['job_form_drafts', 'location->'],
            ['candidate_profiles', ''],
            ['candidate_profile_entries', ''],
        ] as [$table, $prefix]) {
            DB::table($table)
                ->whereRaw('CAST(json_extract(data, ?) AS INTEGER) = ?', [
                    '$.'.str_replace('->', '.', $prefix).'city_id', $city,
                ])
                ->update(['data->'.$prefix.'region_id' => $region]);
        }

        if (Schema::hasColumns('company_profiles', ['city_id', 'region_id'])) {
            DB::table('company_profiles')->where('city_id', $city)->update(['region_id' => $region]);
        }

        if ($region !== null) {
            DB::update(<<<'SQL'
                UPDATE candidate_profiles
                   SET data = json_insert(data, '$.job_preferences.preferred_regions[#]', ?)
                 WHERE json_array_length(data, '$.job_preferences.preferred_regions') > 0
                   AND ? IN (SELECT CAST(value AS INTEGER) FROM json_each(data, '$.job_preferences.preferred_cities'))
                   AND ? NOT IN (SELECT CAST(value AS INTEGER) FROM json_each(data, '$.job_preferences.preferred_regions'))
                SQL, [$region, $city, $region]);
        }
    }
}
