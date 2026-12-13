<?php

namespace App\Filters\CandidateMatching;

use App\Filters\BooleanSearch;
use App\Filters\JsonFlag;
use App\Models\Companies\CompanyProfile;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobCertificationLink;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\JobPreferenceWeight;
use App\Models\Jobs\JobSkill;
use App\Services\CandidateProfiles\WorkPreferences;
use App\Support\MinorUnits;
use Closure;
use Illuminate\Database\Eloquent\Builder;

final class PreferenceRanking
{
    private const EARTH_RADIUS_KM = 6371.0088;

    /**
     * @param  Builder<JobListing>  $jobs
     * @return Builder<JobListing>
     */
    public function apply(Builder $jobs, array $profile, array $skills, array $certifications, bool $specializationVisible): Builder
    {
        $preferences = WorkPreferences::resolve($profile);
        if (in_array($preferences['job_search_status'], ['temporarily_unavailable', 'not_interested'], true)) {
            return $jobs->whereKey([]);
        }

        $job = $jobs->getModel();
        [$location, $locationConflicts] = $this->location($jobs, $profile, $preferences);
        [$conditions, $conditionConflicts] = $this->conditions($job, $preferences);
        [$salary, $salaryConflicts] = $this->salary($job, $preferences);
        $matches = [...$this->positionsAndSkills($job, $profile, $preferences, $skills, $certifications, $specializationVisible), ...$location, ...$conditions, ...$salary];
        if ($matches === []) {
            return $jobs;
        }

        $rules = [...$matches, ...$locationConflicts, ...$conditionConflicts, ...$salaryConflicts];
        $score = JobPreferenceWeight::query()->where('signal', JobPreferenceWeight::POLICY)->select([])
            ->withSum(['signals as preference_score' => static function (Builder $signals) use ($rules): void {
                $signals->where(static function (Builder $weights) use ($rules): void {
                    foreach ($rules as $name => $rule) {
                        $weights->orWhere(static fn (Builder $signal) => $signal->where('signal', $name)->where($rule));
                    }
                });
            }], 'weight')->limit(1);

        return $jobs->where(static function (Builder $eligible) use ($matches): void {
            foreach ($matches as $match) {
                $eligible->orWhere($match);
            }
        })->addSelect(['preference_score' => $score])->orderByDesc('preference_score');
    }

    /** @return array<string, Closure(Builder): mixed> */
    private function positionsAndSkills(JobListing $job, array $profile, array $preferences, array $skills, array $certifications, bool $specializationVisible): array
    {
        $matches = [];
        if (($categories = $preferences['desired_categories']) !== []) {
            $matches['category'] = static fn (Builder $query) => $query
                ->whereIn($job->qualifyColumn('category_id'), Category::query()->visibleForDiscovery()->whereKey($categories)->select('id'))
                ->orWhereExists(self::form($job)->whereHas('additionalCategories', static fn (Builder $other) => $other
                    ->visibleForDiscovery()->whereKey($categories)));
        }
        if (($employment = $preferences['preferred_employment_types']) !== []) {
            $matches['employment_type'] = static fn (Builder $query) => $query->whereIn($job->qualifyColumn('job_type_id'), $employment);
        }
        $stored = (array) ($profile['job_preferences'] ?? []);
        $legacy = (array) ($profile['preferences'] ?? []);
        $positions = array_key_exists('desired_job_title', $stored) ? [$preferences['desired_job_title']] : (array) ($legacy['desired_positions'] ?? []);
        if (($titles = self::searchWords($positions)) !== []) {
            $matches['title'] = static fn (Builder $query) => BooleanSearch::whereContainsAny($query, [$job->qualifyColumn('title')], $titles);
        }
        $groups = [...(array) $preferences['desired_subcategory_codes'], $profile['subcategory_code'] ?? null];
        $occupations = [...(array) $preferences['desired_profession_codes'], ...(array) ($profile['additional_profession_codes'] ?? []), $profile['profession_code'] ?? null];
        // Reuse the configured category and title weights. A text and code match earns each weight once.
        foreach (['category' => ['subcategories', 'subcategory_id', $groups], 'title' => ['professions', 'profession_id', $occupations]] as $signal => [$kind,$column,$codes]) {
            $codes = array_values(array_unique(array_filter($codes, is_string(...))));
            if ($codes === []) {
                continue;
            }
            $previous = $matches[$signal] ?? null;
            $entries = ReferenceEntry::query()->where('kind', $kind)->whereIn('code', $codes)
                ->where('active', true)->withoutInactiveAncestors()->select('id');
            $matches[$signal] = static function (Builder $query) use ($previous, $job, $column, $entries): void {
                $query->whereExists(self::form($job)->whereIn($column, $entries));
                if ($previous) {
                    $query->orWhere($previous);
                }
            };
        }
        if ($specializationVisible && isset($profile['profession_code'], $profile['specialization_id'])) {
            $matches['specialization'] = static fn (Builder $query) => $query->whereExists(self::form($job)
                ->where('specialization_id', $profile['specialization_id'])
                ->whereRelation('profession', 'code', $profile['profession_code']));
        }
        $occupations = array_unique(array_filter($occupations, is_string(...)));
        if ($occupations !== []) {
            $choices = ReferenceEntry::query()->where('kind', 'professions')->whereIn('code', $occupations)
                ->where('active', true)->withoutInactiveAncestors()->pluck('id')->all();
            $links = OccupationReferenceLink::query()->relatedProfessions();
            $related = ReferenceEntry::query()->where('kind', 'professions')->where('active', true)
                ->withoutInactiveAncestors()->whereNotIn('id', $choices)->where(static fn (Builder $near) => $near
                ->whereIn('id', (clone $links)->whereIn('reference_id', $choices)->select('occupation_id'))
                ->orWhereIn('id', (clone $links)->whereIn('occupation_id', $choices)->select('reference_id')));
            $matches['related_profession'] = static fn (Builder $query) => $query
                ->whereIn($job->getQualifiedKeyName(), JobFormDetails::query()
                    ->whereIn('profession_id', $related->select('id'))->select('job_id'));
        }
        if ($skills !== []) {
            $choices = JobSkill::query()->whereIn('skill_id', $skills)
                ->whereHas('skill', static fn (Builder $skill) => $skill->visibleForDiscovery())->select('job_listing_id');
            $matches['skills'] = static fn (Builder $query) => $query->whereIn($job->getQualifiedKeyName(), $choices);
            $matches['required_skill'] = static fn (Builder $query) => $query->whereIn($job->getQualifiedKeyName(),
                (clone $choices)->where('required', true));
        }
        if ($certifications !== []) {
            foreach (['required_certification' => true, 'preferred_certification' => false] as $signal => $required) {
                $matches[$signal] = static fn (Builder $query) => $query->whereIn($job->getQualifiedKeyName(),
                    JobCertificationLink::query()->where('required', $required)->whereIn('certification_id', $certifications)->select('job_id'));
            }
        }

        $selectedIndustries = $preferences['preferred_industries'] === [] ? collect() : ReferenceEntry::query()
            ->where('kind', 'industries')->where('active', true)->withoutInactiveAncestors()->whereKey($preferences['preferred_industries'])
            ->get(['id', 'code', 'name']);
        $industryIds = $selectedIndustries->pluck('id')->all();
        $industries = $selectedIndustries->flatMap(static fn (ReferenceEntry $entry): array => [$entry->code, $entry->name])->unique()->all();
        if (! array_key_exists('preferred_industries', $stored)) {
            $industries = [...$industries, ...(array) ($legacy['industries'] ?? [])];
        }
        if ($preferences['preferred_industries'] !== [] || $industries !== []) {
            $matches['industry'] = static fn (Builder $query) => $query->whereExists(
                CompanyProfile::query()->select('company_id')->whereColumn('company_id', $job->qualifyColumn('company_id'))
                    ->where(static fn (Builder $companies) => $companies->whereIn('industry_id', $industryIds)
                        ->when($industries !== [], static fn (Builder $matches) => $matches
                            ->orWhere(static fn (Builder $legacy) => $legacy->whereNull('industry_id')
                                ->where(static fn (Builder $labels) => self::whereFoldedIn($labels, 'industry', $industries))))),
            );
        }

        return $matches;
    }

    /** @param Builder<JobListing> $jobs */
    private function location(Builder $jobs, array $profile, array $preferences): array
    {
        $job = $jobs->getModel();
        $matches = $conflicts = [];
        $restricted = static fn (Builder $query) => self::whereMode($query, $job, ['remote'])
            ->whereExists(self::form($job)->whereJsonLength('data->location->remote_countries', '>', 0));
        if (($countries = $preferences['preferred_countries']) !== []) {
            $names = Country::query()->whereIn('code', $countries)->pluck('name')->all();
            $remoteCountries = array_values(array_unique(array_merge(...array_map(static function (string $code): array {
                $lower = strtolower($code);

                return [$code, $lower, ucfirst($lower), lcfirst($code)];
            }, $countries))));
            $admitted = static function (Builder $query) use ($job, $remoteCountries): void {
                $query->whereExists(self::form($job)->where(static function (Builder $form) use ($remoteCountries): void {
                    foreach ($remoteCountries as $country) {
                        $form->orWhereJsonContains('data->location->remote_countries', $country);
                    }
                }));
            };
            $matches['country'] = static fn (Builder $query) => $query
                ->where(static fn (Builder $remote) => $remote->where($restricted)->where($admitted))
                ->orWhere(static fn (Builder $local) => $local->whereNot($restricted)
                    ->where(static fn (Builder $place) => $place->whereExists(self::form($job)
                        ->where(static fn (Builder $form) => self::whereFoldedIn($form, 'data->location->country', $countries)))
                        ->when($names !== [], static fn (Builder $known) => $known->orWhere(static fn (Builder $legacy) => $legacy
                            ->whereNotExists(self::form($job)->whereNotNull('data->location->country'))
                            ->where(static fn (Builder $named) => self::whereFoldedIn($named, $job->qualifyColumn('country'), $names))))));
            $conflicts['country_conflict'] = static fn (Builder $query) => $query->where($restricted)->whereNot($admitted);
        }
        if (($regions = $preferences['preferred_regions']) !== []) {
            $matches['region'] = static fn (Builder $query) => $query->whereNot($restricted)->whereExists(
                self::form($job)->whereIn('data->location->region_id', self::jsonIdentifiers($regions)),
            );
        }
        if (($cities = $preferences['preferred_cities']) !== []) {
            $names = City::query()->whereKey($cities)->get(['id', 'code', 'name'])
                ->flatMap(static fn (City $city) => [$city->code ?: 'city-'.$city->getKey(), $city->name])->unique()->all();
            $matches['city'] = static fn (Builder $query) => $query->whereNot($restricted)
                ->where(static fn (Builder $places) => $places
                    ->whereExists(self::form($job)->whereIn('data->location->city_id', self::jsonIdentifiers($cities)))
                    ->when($names !== [], static fn (Builder $named) => $named->orWhere(static fn (Builder $legacy) => $legacy
                        ->whereNotExists(self::form($job)->whereNotNull('data->location->city_id'))
                        ->where(static fn (Builder $location) => $location
                            ->whereExists(self::form($job)->where(static fn (Builder $form) => self::whereFoldedIn($form, 'data->location->city_name', $names)))
                            ->orWhere(static fn (Builder $saved) => $saved
                                ->whereNotExists(self::form($job)->whereNotNull('data->location->city_name'))
                                ->where(static fn (Builder $display) => self::whereFoldedIn($display, $job->qualifyColumn('city'), $names)))))));
        }

        $legacyLocations = [];
        $stored = (array) ($profile['job_preferences'] ?? []);
        $legacy = (array) ($profile['preferences'] ?? []);
        foreach (['preferred_cities' => 'cities', 'preferred_countries' => 'countries'] as $name => $oldName) {
            if (! array_key_exists($name, $stored)) {
                $legacyLocations = [...$legacyLocations, ...(array) ($legacy[$oldName] ?? [])];
            }
        }
        if (($terms = self::searchWords($legacyLocations)) !== []) {
            $matches['legacy_location'] = static function (Builder $query) use ($job, $terms, $restricted): void {
                $query->whereNot($restricted);
                BooleanSearch::whereContainsAny($query, [$job->qualifyColumn('location')], $terms);
            };
        }
        if ($preferences['willing_to_relocate'] === true) {
            $matches['relocation'] = static fn (Builder $query) => $query->whereExists(JsonFlag::enabled(self::form($job), 'data->location->relocation'));
        }

        [$radius, $radiusConflict] = $this->radius($jobs, $preferences);
        if ($radius !== null) {
            $matches['radius'] = $radius;
            $conflicts['radius_conflict'] = $radiusConflict;
        }

        return [$matches, $conflicts];
    }

    /**
     * @param  Builder<JobListing>  $jobs
     * @return array{?Closure, ?Closure}
     */
    private function radius(Builder $jobs, array $preferences): array
    {
        $distance = $preferences['search_radius'];
        if ($distance === null || $distance < 0) {
            return [null, null];
        }

        $origin = $preferences['search_origin'];
        if ($origin === null && count($preferences['preferred_cities']) === 1) {
            $origin = City::query()->where('is_active', true)->find($preferences['preferred_cities'][0], ['latitude', 'longitude'])
                ?->only(['latitude', 'longitude']);
        }
        $center = JobFormDetails::coordinatePair($origin['latitude'] ?? null, $origin['longitude'] ?? null);
        if ($center === null) {
            return [null, null];
        }

        $job = $jobs->getModel();
        $visible = (clone $jobs)->withoutEagerLoads()->reorder()->select($job->getQualifiedKeyName());
        $availableForms = JobFormDetails::query()->whereIn('job_id', $visible);
        $knownCities = City::query()->where('is_active', true)->whereNotNull('latitude')->whereNotNull('longitude');
        $selectedCities = (clone $availableForms)->whereNull('preference_latitude')->select('data->location->city_id');
        $citiesNear = self::boundingBox((clone $knownCities)->whereIn('id', $selectedCities), 'latitude', 'longitude', $center, $distance)
            ->select(['id', 'latitude', 'longitude'])->lazyById(256)
            ->filter(static fn (City $city) => self::withinDistance($center, $city->latitude, $city->longitude, $distance))
            ->map(static fn (City $city): int => (int) $city->getKey())->all();
        $jobsNear = self::boundingBox($availableForms, 'preference_latitude', 'preference_longitude', $center, $distance)
            ->select(['job_id', 'preference_latitude', 'preference_longitude'])->lazyById(256)
            ->filter(static fn (JobFormDetails $form) => self::withinDistance(
                $center, $form->getAttribute('preference_latitude'), $form->getAttribute('preference_longitude'), $distance,
            ))->map(static fn (JobFormDetails $form): int => (int) $form->getKey())->all();
        $inRange = static fn (Builder $query) => $query
            ->whereNot(static fn (Builder $remote) => self::whereMode($remote, $job, ['remote']))
            ->whereExists(self::form($job)->where(static fn (Builder $places) => $places->whereKey($jobsNear)
                ->orWhere(static fn (Builder $byCity) => $byCity->whereNull('preference_latitude')
                    ->whereIn('data->location->city_id', self::jsonIdentifiers($citiesNear)))));
        $outside = static fn (Builder $query) => $query
            ->whereNot(static fn (Builder $remote) => self::whereMode($remote, $job, ['remote']))
            ->whereExists(self::form($job)->where(static fn (Builder $known) => $known->whereNotNull('preference_latitude')
                ->orWhereIn('data->location->city_id', $knownCities->select('id'))))
            ->whereNot($inRange)
            ->when($preferences['willing_to_relocate'] === true, static fn (Builder $supported) => $supported
                ->whereNotExists(JsonFlag::enabled(self::form($job), 'data->location->relocation')));

        return [$inRange, $outside];
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $points
     * @param  array{float, float}  $center
     * @return Builder<T>
     */
    private static function boundingBox(Builder $points, string $latitude, string $longitude, array $center, int $distance): Builder
    {
        $angularDistance = $distance / self::EARTH_RADIUS_KM;
        $latitudeDelta = rad2deg($angularDistance);
        [$south, $north] = [$center[0] - $latitudeDelta, $center[0] + $latitudeDelta];
        $points->whereBetween($latitude, [$south, $north]);
        if ($south <= -90 || $north >= 90) {
            return $points;
        }

        $longitudeDelta = rad2deg(asin(min(1.0, sin($angularDistance) / cos(deg2rad($center[0])))));
        [$west, $east] = [$center[1] - $longitudeDelta, $center[1] + $longitudeDelta];

        return match (true) {
            $west < -180 => $points->where(static fn (Builder $across) => $across
                ->where($longitude, '>=', $west + 360)->orWhere($longitude, '<=', $east)),
            $east > 180 => $points->where(static fn (Builder $across) => $across
                ->where($longitude, '>=', $west)->orWhere($longitude, '<=', $east - 360)),
            default => $points->whereBetween($longitude, [$west, $east]),
        };
    }

    /** @param array{float, float} $center */
    private static function withinDistance(array $center, mixed $latitude, mixed $longitude, int $distance): bool
    {
        $point = JobFormDetails::coordinatePair($latitude, $longitude);
        if ($point === null) {
            return false;
        }

        $latDifference = deg2rad($point[0] - $center[0]);
        $lonDifference = deg2rad($point[1] - $center[1]);
        $arc = sin($latDifference / 2) ** 2 + cos(deg2rad($center[0])) * cos(deg2rad($point[0])) * sin($lonDifference / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(sqrt(min(1.0, max(0.0, $arc)))) <= $distance;
    }

    private function conditions(JobListing $job, array $preferences): array
    {
        $matches = $conflicts = [];
        $atOffice = ['onsite', 'hybrid'];
        if (($modes = $preferences['preferred_work_modes']) !== []) {
            $mode = static fn (Builder $query) => self::whereMode($query, $job, $modes);
            $matches['work_mode'] = $mode;
            $conflicts['work_mode_conflict'] = static fn (Builder $query) => $query
                ->where(static fn (Builder $known) => $known->whereNotNull($job->qualifyColumn('matching_requirements->work_format'))
                    ->orWhereExists(self::form($job)->whereNotNull('data->work_format')))
                ->whereNot($mode);
        }

        $remote = $preferences['remote_work_preference'];
        if ($remote === 'not_preferred') {
            $matches['office_preference'] = static fn (Builder $query) => self::whereMode($query, $job, $atOffice);
        } elseif (in_array($remote, ['preferred', 'required'], true)) {
            $matches[$remote === 'required' ? 'remote_requirement' : 'remote_preference'] = static fn (Builder $query) => self::whereMode($query, $job, ['remote']);
            if ($remote === 'required') {
                $conflicts['remote_conflict'] = static fn (Builder $query) => self::whereMode($query, $job, $atOffice);
            }
        }

        if (($contracts = $preferences['preferred_contract_types']) !== []) {
            $contracts = [...$contracts, ...ReferenceEntry::query()->where('kind', 'contract_types')->whereIn('code', $contracts)->pluck('name')->all()];
            $matches['contract'] = static fn (Builder $query) => $query->whereExists(
                self::form($job)->where(static fn (Builder $form) => self::whereFoldedIn($form, 'data->conditions->contract_type', $contracts)),
            );
        }
        if (($schedule = self::searchWords([$preferences['preferred_schedule']])) !== []) {
            $matches['schedule'] = static fn (Builder $query) => $query->whereExists(self::form($job)
                ->where(static fn (Builder $form) => BooleanSearch::whereContainsAny($form, ['data->conditions->schedule'], $schedule)));
        }

        $hasTravel = static fn (Builder $query) => $query->whereExists(self::form($job)
            ->where(static fn (Builder $form) => JsonFlag::enabled($form, 'data->conditions->business_travel_required', true)
                ->orWhere(static fn (Builder $legacy) => $legacy->whereNull('data->conditions->business_travel_required')
                    ->whereIn('data->conditions->travel_percent', self::jsonIdentifiers(range(1, 100))))));
        if ($preferences['willing_to_travel'] === true) {
            $matches['travel'] = $hasTravel;
        } elseif ($preferences['willing_to_travel'] === false) {
            $matches['no_travel'] = static fn (Builder $query) => $query->whereExists(self::form($job)
                ->where(static fn (Builder $form) => JsonFlag::enabled($form, 'data->conditions->business_travel_required', false)
                    ->orWhere(static fn (Builder $legacy) => $legacy->whereNull('data->conditions->business_travel_required')
                        ->whereIn('data->conditions->travel_percent', [0, '0']))));
            $conflicts['travel_conflict'] = $hasTravel;
        }

        $available = $preferences['availability_date'];
        if ($preferences['notice_period'] !== null) {
            $noticeEnds = today()->addDays($preferences['notice_period'])->toDateString();
            $available = $available === null ? $noticeEnds : max($available, $noticeEnds);
        }
        if ($available !== null) {
            $today = today()->toDateString();
            $matches['availability'] = static fn (Builder $query) => $query->whereExists(self::form($job)
                ->where('data->conditions->starts_on', '>=', $available));
            $conflicts['availability_conflict'] = static fn (Builder $query) => $query->whereExists(self::form($job)
                ->where('data->conditions->starts_on', '>=', $today)->where('data->conditions->starts_on', '<', $available));
        }

        return [$matches, $conflicts];
    }

    private function salary(JobListing $job, array $preferences): array
    {
        $currency = $preferences['expected_salary_currency'];
        $period = $preferences['expected_salary_period'];
        $minimum = MinorUnits::of($preferences['expected_salary_min'], $currency);
        $maximum = MinorUnits::of($preferences['expected_salary_max'], $currency);
        if ($period === null || ($minimum === null && $maximum === null)) {
            return [[], []];
        }

        $basis = $preferences['expected_salary_tax_type'];
        $salary = static fn (): Builder => JsonFlag::enabled(self::form($job), 'data->salary->visible')
            ->whereLike('data->salary->currency', strtoupper($currency))
            ->whereLike('data->salary->period', $period)
            ->when($basis !== null, static fn (Builder $form) => $form->whereLike('data->salary->basis', $basis));
        $matches = ['salary' => static fn (Builder $query) => $query->whereExists($salary()
            ->when($minimum !== null, static fn (Builder $form) => self::whereSalaryBound($form, 'salary_max_minor', 'salary_min_minor', '>=', $minimum))
            ->when($maximum !== null, static fn (Builder $form) => self::whereSalaryBound($form, 'salary_min_minor', 'salary_max_minor', '<=', $maximum)))];
        $conflicts = [];
        if ($minimum !== null) {
            $conflicts['salary_below'] = static fn (Builder $query) => $query->whereExists($salary()->where('salary_max_minor', '<', $minimum));
        }
        if ($maximum !== null) {
            $conflicts['salary_above'] = static fn (Builder $query) => $query->whereExists($salary()->where('salary_min_minor', '>', $maximum));
        }

        return [$matches, $conflicts];
    }

    private static function whereSalaryBound(Builder $form, string $main, string $fallback, string $operator, int $limit): Builder
    {
        return $form->where(static fn (Builder $range) => $range->where($main, $operator, $limit)
            ->orWhere(static fn (Builder $oneEnd) => $oneEnd->whereNull($main)->where($fallback, $operator, $limit)));
    }

    private static function whereMode(Builder $query, JobListing $job, array $modes): Builder
    {
        if (in_array('onsite', $modes, true)) {
            $modes = [...$modes, 'office', 'on-site'];
        }
        $legacyMode = $job->qualifyColumn('matching_requirements->work_format');

        return $query->where(static fn (Builder $formats) => $formats
            ->whereExists(self::form($job)->where(static fn (Builder $form) => self::whereFoldedIn($form, 'data->work_format', $modes)))
            ->orWhere(static fn (Builder $legacy) => $legacy->whereNotNull($legacyMode)->whereNotExists(self::form($job)->whereNotNull('data->work_format'))
                ->where(static fn (Builder $saved) => self::whereFoldedIn($saved, $legacyMode, $modes))));
    }

    /** @return Builder<JobFormDetails> */
    private static function form(JobListing $job): Builder
    {
        return JobFormDetails::query()->whereColumn('job_id', $job->getQualifiedKeyName())->select('job_id');
    }

    private static function whereFoldedIn(Builder $query, string $field, array $values): void
    {
        foreach (array_unique($values) as $value) {
            BooleanSearch::whereCaseInsensitiveEquals($query, $field, $value, 'or');
        }
    }

    /** @return list<string> */
    private static function searchWords(array $values): array
    {
        return array_values(array_unique(array_filter(array_map(static fn ($value) => is_string($value) ? trim($value) : '', $values),
            static fn (string $value): bool => $value !== '',
        )));
    }

    /** @return list<int|string> */
    private static function jsonIdentifiers(array $values): array
    {
        return [...$values, ...array_map(strval(...), $values)];
    }
}
