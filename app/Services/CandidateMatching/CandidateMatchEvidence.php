<?php

namespace App\Services\CandidateMatching;

use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\CandidateProfiles\WorkPreferences;
use App\Support\MinorUnits;
use App\Support\SalaryAmounts;
use Illuminate\Support\Arr;

final class CandidateMatchEvidence
{
    private const LANGUAGE_LEVELS = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native'];

    public static function calculate(JobListing $job, User $candidate, array $visibleFields): array
    {
        $record = $candidate->careerProfile;
        $profile = $record?->data ?? [];
        $legacy = $profile['preferences'] ?? [];
        $current = $profile['job_preferences'] ?? [];
        $requirements = $job->matching_requirements ?? [];
        $form = $job->jobFormDetails?->data ?? [];
        $criteria = [];

        if ($job->skills->isNotEmpty()) {
            $matched = $candidate->skills->intersect($job->skills)->pluck('name')->values()->all();
            $criteria['skills'] = [
                'score' => $candidate->skills->isEmpty() ? null : count($matched) / $job->skills->count(),
                'matched' => $matched,
                'listed' => $job->skills->pluck('name')->values()->all(),
            ];
        }
        if (isset($requirements['minimum_experience_years']) && in_array('work_history', $visibleFields, true)) {
            $experience = $profile['experience_years'] ?? null;
            $criteria['experience'] = [
                'score' => $experience === null ? null : (int) ($experience >= $requirements['minimum_experience_years']),
                'observed' => $experience,
                'required' => $requirements['minimum_experience_years'],
            ];
        }
        if (isset($requirements['maximum_salary']) && in_array('salary_expectations', $visibleFields, true)) {
            $observed = self::comparableSalary($current, $legacy, $requirements, $form['salary']['basis'] ?? null,
                $record?->expected_salary_min_minor);
            $required = $job->matching_salary_max_minor ?? SalaryAmounts::matching($requirements);
            $scale = MinorUnits::scale($requirements['salary_currency'] ?? null);
            $criteria['salary'] = [
                'score' => $observed === null || $required === null ? null : (int) ($observed <= $required),
                'observed' => $observed === null || $scale === null ? null : json_decode(MinorUnits::major($observed, $scale), flags: JSON_THROW_ON_ERROR),
                'required' => $requirements['maximum_salary'],
            ];
        }
        if (! empty($requirements['work_format'])) {
            $formats = Arr::get($current, 'preferred_work_modes', $legacy['work_formats'] ?? []);
            $criteria['work_format'] = self::compareList($formats ?? [], $requirements['work_format']);
        }
        if ($job->country !== null || $job->city !== null) {
            $criteria['location'] = self::compareLocation($job, $current, $legacy, $form['location'] ?? []);
        }
        if (! empty($requirements['education_level']) && in_array('education', $visibleFields, true)) {
            $levels = $candidate->careerEntries->where('type', 'education')->pluck('data.education_level')->filter()->all();
            $criteria['education'] = self::compareList($levels, $requirements['education_level']);
        }
        if (! empty($requirements['language']) && ! empty($requirements['language_level'])) {
            $level = $candidate->careerEntries->where('type', 'language')
                ->first(fn ($entry) => strcasecmp($entry->data['language'] ?? '', $requirements['language']) === 0
                    || strcasecmp($entry->data['language_code'] ?? '', $requirements['language']) === 0)?->data['proficiency'] ?? null;
            $position = array_search($level, self::LANGUAGE_LEVELS, true);
            $required = array_search($requirements['language_level'], self::LANGUAGE_LEVELS, true);
            $criteria['language'] = [
                'score' => $position === false || $required === false ? null : (int) ($position >= $required),
                'observed' => $level,
                'required' => $requirements['language'].' '.$requirements['language_level'],
            ];
        }

        $measured = array_filter(array_column($criteria, 'score'), fn ($score) => $score !== null);

        return [
            'percent' => $measured === [] ? null : (int) round(100 * array_sum($measured) / count($measured)),
            'measured_criteria' => count($measured),
            'configured_criteria' => count($criteria),
            'criteria' => $criteria,
        ];
    }

    private static function comparableSalary(array $current, array $legacy, array $requirements, ?string $jobBasis, ?int $storedMinor): ?int
    {
        $currency = Arr::get($current, 'expected_salary_currency', $legacy['currency'] ?? null);
        $period = Arr::get($current, 'expected_salary_period', $legacy['salary_period'] ?? null);
        $requiredPeriod = $requirements['salary_period'] ?? null;
        $candidateBasis = $current['expected_salary_tax_type'] ?? null;
        if ($currency === null || $period === null || $requiredPeriod === null
            || strtoupper($currency) !== strtoupper($requirements['salary_currency'] ?? '')
            || (WorkPreferences::LEGACY_PERIODS[$period] ?? $period) !== (WorkPreferences::LEGACY_PERIODS[$requiredPeriod] ?? $requiredPeriod)
            || ($candidateBasis !== null && in_array($jobBasis, ['gross', 'net'], true) && $candidateBasis !== $jobBasis)) {
            return null;
        }

        return $storedMinor ?? MinorUnits::of(Arr::get($current, 'expected_salary_min', $legacy['minimum_salary'] ?? null), $currency);
    }

    private static function compareLocation(JobListing $job, array $current, array $legacy, array $location): array
    {
        $place = $job->city ?? $job->country;
        foreach (['preferred_cities' => 'city_id', 'preferred_regions' => 'region_id', 'preferred_countries' => 'country'] as $preference => $field) {
            $observed = $current[$preference] ?? [];
            if ($observed !== []) {
                if (! isset($location[$field])) {
                    return ['score' => null, 'observed' => $observed, 'required' => $place];
                }

                return [...self::compareList($observed, (string) $location[$field]), 'required' => $place];
            }
        }

        $currentKey = $job->city !== null ? 'preferred_cities' : 'preferred_countries';
        $legacyKey = $job->city !== null ? 'cities' : 'countries';
        $preferred = Arr::get($current, $currentKey, $legacy[$legacyKey] ?? []);

        return self::compareList($preferred ?? [], $place);
    }

    private static function compareList(array $observed, string $required): array
    {
        $comparable = array_map(fn ($value) => mb_strtolower((string) $value), $observed);

        return [
            'score' => $observed === [] ? null : (int) in_array(mb_strtolower($required), $comparable, true),
            'observed' => $observed,
            'required' => $required,
        ];
    }
}
