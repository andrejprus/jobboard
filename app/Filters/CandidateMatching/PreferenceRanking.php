<?php

namespace App\Filters\CandidateMatching;

use App\Models\Geography\City;
use App\Services\CandidateProfiles\WorkPreferences;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\MinorUnits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PreferenceRanking
{
    /** @var list<array{sql: string, values: array, weight: int}> */
    private array $signals = [];

    /** @var list<array{sql: string, values: array, weight: int}> */
    private array $conflicts = [];

    private string $jobData = 'NULL';

    private string $industry = 'NULL';

    public function __construct(private readonly ReferenceCatalog $references) {}

    public function apply(Builder $jobs, array $profile, array $skills): Builder
    {
        $preferences = WorkPreferences::resolve($profile);
        if (in_array($preferences['job_search_status'], ['temporarily_unavailable', 'not_interested'], true)) {
            return $jobs->whereRaw('0 = 1');
        }

        if (Schema::hasTable('job_form_details')) {
            $jobs->leftJoinSub(DB::table('job_form_details')->select('job_id', 'data', 'salary_min_minor', 'salary_max_minor'), 'preference_job', 'preference_job.job_id', '=', 'job_listings.id');
            $this->jobData = 'preference_job.data';
        }

        if ($preferences['preferred_industries'] !== [] || ! empty($profile['preferences']['industries'])) {
            $jobs->leftJoinSub(DB::table('company_profiles')->select('company_id', 'industry'), 'preference_company', 'preference_company.company_id', '=', 'job_listings.company_id');
            $this->industry = 'preference_company.industry';
        }

        $this->positionsAndSkills($profile, $preferences, $skills);
        $this->location($preferences, $profile, $jobs);
        $this->conditions($preferences);
        $this->salary($preferences);

        if ($this->signals === []) {
            return $jobs;
        }

        $positive = implode(' OR ', array_map(fn (array $signal) => '('.$signal['sql'].')', $this->signals));
        $score = [...$this->signals, ...$this->conflicts];
        $order = implode(' + ', array_map(fn (array $signal) => 'CASE WHEN '.$signal['sql'].' THEN '.$signal['weight'].' ELSE 0 END', $score));

        return $jobs->whereRaw('('.$positive.')', array_merge(...array_column($this->signals, 'values')))
            ->orderByRaw('('.$order.') DESC', array_merge(...array_column($score, 'values')));
    }

    private function positionsAndSkills(array $profile, array $preferences, array $skills): void
    {
        $this->choice('job_listings.category_id', $preferences['desired_categories'], 3);
        $this->choice('job_listings.job_type_id', $preferences['preferred_employment_types'], 2);

        $positionList = array_key_exists('desired_job_title', (array) ($profile['job_preferences'] ?? []))
            ? [$preferences['desired_job_title']]
            : (array) ($profile['preferences']['desired_positions'] ?? []);
        $this->containsAny('job_listings.title', $positionList, 6);

        if ($skills !== []) {
            $this->match('EXISTS (SELECT 1 FROM job_skill WHERE job_skill.job_listing_id = job_listings.id AND job_skill.skill_id IN ('.$this->parameters($skills).'))', $skills, 3);
        }

        $industries = $this->labels('industries', $preferences['preferred_industries']);
        if (! array_key_exists('preferred_industries', (array) ($profile['job_preferences'] ?? []))) {
            $industries = [...$industries, ...(array) ($profile['preferences']['industries'] ?? [])];
        }
        $this->choice("LOWER({$this->industry})", array_values(array_unique(array_map(mb_strtolower(...), $industries))), 2);
    }

    private function location(array $preferences, array $profile, Builder $jobs): void
    {
        $country = $this->jobField('location.country');
        $region = $this->jobField('location.region_id');
        $city = $this->jobField('location.city_id');
        $cityName = $this->jobField('location.city_name');

        $countryCodes = $preferences['preferred_countries'];
        $remoteCountries = $this->jobField('location.remote_countries');
        $restrictedRemote = 'COALESCE('.$this->workMode().", '') = 'remote' AND COALESCE(json_array_length({$remoteCountries}), 0) > 0";
        if ($countryCodes !== []) {
            $params = $this->parameters($countryCodes);
            $countryNames = array_map(mb_strtolower(...), $this->codeLabels('countries', $countryCodes));
            $describedCountry = $countryNames === [] ? '0 = 1' : 'LOWER(job_listings.country) IN ('.$this->parameters($countryNames).')';
            $eligible = "EXISTS (SELECT 1 FROM json_each({$remoteCountries}) WHERE UPPER(value) IN ({$params}))";
            $this->match("({$restrictedRemote} AND {$eligible}) OR (NOT ({$restrictedRemote}) AND (UPPER({$country}) IN ({$params}) OR ({$country} IS NULL AND {$describedCountry})))",
                [...$countryCodes, ...$countryCodes, ...$countryNames], 2);
            $this->conflict("{$restrictedRemote} AND NOT ({$eligible})", $countryCodes, -3);
        }

        if ($preferences['preferred_regions'] !== []) {
            $regions = $preferences['preferred_regions'];
            $this->match("NOT ({$restrictedRemote}) AND CAST({$region} AS INTEGER) IN (".$this->parameters($regions).')', $regions, 2);
        }
        $cityIds = $preferences['preferred_cities'];
        if ($cityIds !== []) {
            $names = array_map(mb_strtolower(...), $this->labels('cities', $cityIds));
            $namedCity = $names === [] ? '0 = 1' : "LOWER(COALESCE({$cityName}, job_listings.city)) IN (".$this->parameters($names).')';
            $this->match("NOT ({$restrictedRemote}) AND (CAST({$city} AS INTEGER) IN (".$this->parameters($cityIds).") OR ({$city} IS NULL AND {$namedCity}))", [...$cityIds, ...$names], 3);
        }

        $legacy = (array) ($profile['preferences'] ?? []);
        $stored = (array) ($profile['job_preferences'] ?? []);
        $legacyLocations = [];
        foreach (['preferred_cities' => 'cities', 'preferred_countries' => 'countries'] as $field => $legacyField) {
            if (! array_key_exists($field, $stored)) {
                $legacyLocations = [...$legacyLocations, ...(array) ($legacy[$legacyField] ?? [])];
            }
        }
        $this->containsAny("CASE WHEN NOT ({$restrictedRemote}) THEN job_listings.location END", $legacyLocations, 2);

        if ($preferences['willing_to_relocate'] === true) {
            $this->match($this->jobField('location.relocation').' = 1', [], 1);
        }

        $this->radius($jobs, $preferences);
    }

    private function radius(Builder $jobs, array $preferences): void
    {
        if ($preferences['search_radius'] === null || $this->jobData === 'NULL') {
            return;
        }

        $center = $preferences['search_origin'];
        if ($center === null && count($preferences['preferred_cities']) === 1) {
            $center = City::query()->where('is_active', true)->find($preferences['preferred_cities'][0], ['latitude', 'longitude'])?->only(['latitude', 'longitude']);
        }
        if (! isset($center['latitude'], $center['longitude'])) {
            return;
        }

        $jobs->leftJoin('cities as preference_city', fn ($join) => $join
            ->on('preference_city.id', '=', DB::raw($this->jobField('location.city_id')))
            ->where('preference_city.is_active', true));
        $latitude = $this->jobField('location.latitude');
        $longitude = $this->jobField('location.longitude');
        $lat = "CASE WHEN {$latitude} IS NOT NULL AND {$longitude} IS NOT NULL THEN {$latitude} ELSE preference_city.latitude END";
        $lon = "CASE WHEN {$latitude} IS NOT NULL AND {$longitude} IS NOT NULL THEN {$longitude} ELSE preference_city.longitude END";
        $workMode = $this->workMode();
        // Haversine distance. Clamp the intermediate value against floating-point rounding at the antipode.
        $distance = "12742.0176 * asin(sqrt(MIN(1.0, MAX(0.0, pow(sin(radians((CAST({$lat} AS REAL) - CAST(? AS REAL)) / 2.0)), 2)
            + cos(radians(CAST(? AS REAL))) * cos(radians(CAST({$lat} AS REAL)))
            * pow(sin(radians((CAST({$lon} AS REAL) - CAST(? AS REAL)) / 2.0)), 2)))))";
        $known = "{$lat} IS NOT NULL AND {$lon} IS NOT NULL AND COALESCE({$workMode}, '') <> 'remote'";
        $values = [$center['latitude'], $center['latitude'], $center['longitude'], $preferences['search_radius']];
        $this->match("{$known} AND ({$distance}) <= CAST(? AS REAL)", $values, 4);

        $relocation = $preferences['willing_to_relocate'] === true ? ' AND COALESCE('.$this->jobField('location.relocation').', 0) <> 1' : '';
        $this->conflict("{$known}{$relocation} AND ({$distance}) > CAST(? AS REAL)", $values, -3);
    }

    private function conditions(array $preferences): void
    {
        $mode = $this->workMode();
        $modes = $preferences['preferred_work_modes'];
        $this->choice($mode, $modes, 2);
        if ($modes !== []) {
            $this->conflict("{$mode} IS NOT NULL AND {$mode} NOT IN (".$this->parameters($modes).')', $modes, -1);
        }

        match ($preferences['remote_work_preference']) {
            'preferred' => $this->match("{$mode} = 'remote'", [], 2),
            'required' => $this->matchRemoteOnly($mode),
            'not_preferred' => $this->match("{$mode} IN ('onsite', 'hybrid')", [], 2),
            default => null,
        };

        $contracts = $preferences['preferred_contract_types'];
        if ($contracts !== []) {
            $contractNames = $this->codeLabels('contract_types', $contracts);
            $values = array_values(array_unique(array_map(mb_strtolower(...), [...$contracts, ...$contractNames])));
            $this->choice('LOWER('.$this->jobField('conditions.contract_type').')', $values, 2);
        }
        $this->containsAny($this->jobField('conditions.schedule'), [$preferences['preferred_schedule']], 2);

        $travel = $this->jobField('conditions.travel_percent');
        $requiresTravel = 'COALESCE('.$this->jobField('conditions.business_travel_required').", CASE WHEN {$travel} IS NOT NULL THEN CAST({$travel} AS INTEGER) > 0 END)";
        if ($preferences['willing_to_travel'] === false) {
            $this->match("{$requiresTravel} = 0", [], 1);
            $this->conflict("{$requiresTravel} = 1", [], -2);
        } elseif ($preferences['willing_to_travel'] === true) {
            $this->match("{$requiresTravel} = 1", [], 1);
        }

        $availableAt = $preferences['availability_date'];
        if ($preferences['notice_period'] !== null) {
            $noticeEnds = today()->addDays($preferences['notice_period'])->toDateString();
            $availableAt = $availableAt === null ? $noticeEnds : max($availableAt, $noticeEnds);
        }
        if ($availableAt !== null) {
            $start = $this->jobField('conditions.starts_on');
            $this->match("{$start} >= ?", [$availableAt], 2);
            $this->conflict("{$start} >= ? AND {$start} < ?", [today()->toDateString(), $availableAt], -2);
        }
    }

    private function matchRemoteOnly(string $mode): void
    {
        $this->match("{$mode} = 'remote'", [], 3);
        $this->conflict("{$mode} IN ('onsite', 'hybrid')", [], -4);
    }

    private function salary(array $preferences): void
    {
        $preferredCurrency = $preferences['expected_salary_currency'];
        $minimum = MinorUnits::of($preferences['expected_salary_min'], $preferredCurrency);
        $maximum = MinorUnits::of($preferences['expected_salary_max'], $preferredCurrency);
        if ($this->jobData === 'NULL' || ($minimum === null && $maximum === null) || $preferences['expected_salary_period'] === null) {
            return;
        }

        $minMinor = 'preference_job.salary_min_minor';
        $maxMinor = 'preference_job.salary_max_minor';
        $visible = $this->jobField('salary.visible');
        $currency = $this->jobField('salary.currency');
        $period = $this->jobField('salary.period');
        $basis = $this->jobField('salary.basis');
        // Compare only public salary ranges on the same currency, period and tax basis when specified.
        $scope = "{$visible} = 1 AND UPPER({$currency}) = ? AND LOWER({$period}) = ?";
        $scopeValues = [strtoupper($preferredCurrency), $preferences['expected_salary_period']];
        if ($preferences['expected_salary_tax_type'] !== null) {
            $scope .= " AND LOWER({$basis}) = ?";
            $scopeValues[] = $preferences['expected_salary_tax_type'];
        }

        $parts = [];
        $numbers = [];
        if ($minimum !== null) {
            $parts[] = "COALESCE({$maxMinor}, {$minMinor}) >= CAST(? AS INTEGER)";
            $numbers[] = $minimum;
            $this->conflict("{$scope} AND {$maxMinor} < CAST(? AS INTEGER)", [...$scopeValues, $minimum], -3);
        }
        if ($maximum !== null) {
            $parts[] = "COALESCE({$minMinor}, {$maxMinor}) <= CAST(? AS INTEGER)";
            $numbers[] = $maximum;
            $this->conflict("{$scope} AND {$minMinor} > CAST(? AS INTEGER)", [...$scopeValues, $maximum], -3);
        }

        $this->match($scope.' AND '.implode(' AND ', $parts), [...$scopeValues, ...$numbers], 3);
    }

    private function workMode(): string
    {
        $structured = $this->jobField('work_format');
        $legacy = "json_extract(job_listings.matching_requirements, '$.work_format')";

        return "CASE LOWER(COALESCE({$structured}, {$legacy})) WHEN 'office' THEN 'onsite' WHEN 'on-site' THEN 'onsite' ELSE LOWER(COALESCE({$structured}, {$legacy})) END";
    }

    private function jobField(string $path): string
    {
        return "json_extract({$this->jobData}, '$.{$path}')";
    }

    private function labels(string $kind, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $entries = $this->references->entries($kind, includeInactive: true);
        $column = $kind === 'cities' ? 'id' : 'registry.id';

        return $entries->whereIn($column, $ids)
            ->get(['code', 'name'])->flatMap(fn ($entry) => [$entry->code, $entry->name])->unique()->values()->all();
    }

    private function codeLabels(string $kind, array $codes): array
    {
        $entries = $this->references->entries($kind, includeInactive: true);
        $column = $kind === 'countries' ? 'code' : 'registry.code';

        return $entries->whereIn($column, array_map(mb_strtolower(...), $codes))->pluck('name')->all();
    }

    private function choice(string $field, array $values, int $weight): void
    {
        if ($values !== []) {
            $this->match("{$field} IN (".$this->parameters($values).')', $values, $weight);
        }
    }

    private function containsAny(string $field, array $words, int $weight): void
    {
        $words = array_values(array_unique(array_filter($words, fn ($word) => is_string($word) && trim($word) !== '')));
        if ($words !== []) {
            $this->match(implode(' OR ', array_fill(0, count($words), "{$field} LIKE ? ESCAPE '\\'")),
                array_map(fn (string $word) => '%'.addcslashes(trim($word), '%_\\').'%', $words), $weight);
        }
    }

    private function parameters(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }

    private function match(string $sql, array $values, int $weight): void
    {
        $this->signals[] = compact('sql', 'values', 'weight');
    }

    private function conflict(string $sql, array $values, int $weight): void
    {
        $this->conflicts[] = compact('sql', 'values', 'weight');
    }
}
