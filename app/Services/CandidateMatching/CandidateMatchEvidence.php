<?php

namespace App\Services\CandidateMatching;

use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Services\CandidateProfiles\WorkPreferences;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\MinorUnits;
use App\Support\SalaryAmounts;
use Illuminate\Support\Arr;

final class CandidateMatchEvidence
{
    private const LANGUAGE_LEVELS = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native'];

    public static function target(JobListing $job): ?ReferenceEntry
    {
        $details = $job->relationLoaded('jobFormDetails') ? $job->getRelation('jobFormDetails') : null;
        // Never widen a hidden profession or group into an unrelated match on a visible ancestor.
        foreach (['profession', 'subcategory'] as $name) {
            if ($details && $details->getAttribute($name.'_id') !== null) {
                return $details->relationLoaded($name) ? $details->getRelation($name) : null;
            }
        }
        $category = $job->relationLoaded('category') ? $job->getRelation('category') : null;

        return $category?->relationLoaded('referenceEntry') ? $category->getRelation('referenceEntry') : null;
    }

    /** @return array<int, string> */
    public static function listedSkills(JobListing $job): array
    {
        return $job->relationLoaded('skills') ? $job->getRelation('skills')->mapWithKeys(static fn (Skill $skill) => [
            $skill->id => ReferenceCatalog::label($skill, app()->getLocale(), config('app.fallback_locale')),
        ])->all() : [];
    }

    /** @param array<int, string> $listedSkills */
    public static function calculate(JobListing $job, User $candidate, array $visibleFields, array $listedSkills): array
    {
        $record = $candidate->getRelation('careerProfile');
        $profile = $record->data ?? [];
        $legacy = $profile['preferences'] ?? [];
        $current = $profile['job_preferences'] ?? [];
        $requirements = $job->matching_requirements ?? [];
        $form = $job->jobFormDetails->data ?? [];
        $criteria = [];

        $target = self::target($job);
        if ($target !== null) {
            $comparable = match ($target->kind) {
                'categories' => ['categories', 'subcategories', 'professions'],
                'subcategories' => ['subcategories', 'professions'],
                default => ['professions'],
            };
            $measured = $record?->relationLoaded('visibleOccupations')
                && $record->getRelation('visibleOccupations')->whereIn('kind', $comparable)->isNotEmpty();
            $matches = (bool) $candidate->getAttribute('occupation_matches');
            $related = ! $matches && $target->kind === 'professions' && $candidate->getAttribute('related_occupation');
            $label = ReferenceCatalog::label($target, app()->getLocale(), config('app.fallback_locale'));
            $criteria['occupation'] = [
                'score' => $measured ? (int) $matches : null,
                'matched' => $matches ? [$label] : [],
                ...($related ? ['related' => [$label]] : []),
            ];
        }
        $specialization = $job->jobFormDetails?->selectedSpecialization();
        if ($specialization !== null) {
            $matches = (bool) $candidate->getAttribute('specialization_matches');
            $observed = $record?->relationLoaded('visibleSpecializations')
                && $record->getRelation('visibleSpecializations')->isNotEmpty();
            $criteria['specialization'] = [
                'score' => $matches ? 1 : ($observed ? 0 : null),
                'matched' => $matches ? [ReferenceCatalog::label($specialization, app()->getLocale())] : [],
            ];
        }
        if ($listedSkills !== []) {
            $observed = array_flip($candidate->skills->modelKeys());
            $matched = array_values(array_intersect_key($listedSkills, $observed));
            $required = array_intersect_key($listedSkills, array_flip($form['required_skill_ids'] ?? []));
            // Required skills carry twice the weight. Legacy jobs without priorities retain equal weights.
            $criteria['skills'] = [
                'score' => $candidate->skills->isEmpty() ? null : (count($matched) + count(array_intersect_key($required, $observed)))
                    / (count($listedSkills) + count($required)),
                ...($required ? ['required' => array_values($required), 'preferred' => array_values(array_diff_key($listedSkills, $required))] : []),
                'matched' => $matched,
                'listed' => array_values($listedSkills),
            ];
        }
        if (in_array('education', $visibleFields, true) && $job->jobFormDetails?->relationLoaded('visibleCertifications')
            && $job->jobFormDetails->getRelation('visibleCertifications')->isNotEmpty() && $candidate->relationLoaded('careerEntries')) {
            $available = $job->jobFormDetails->getRelation('visibleCertifications')->mapWithKeys(static fn (ReferenceEntry $entry) => [
                $entry->id => ReferenceCatalog::label($entry, app()->getLocale()),
            ])->all();
            $today = today()->toDateString();
            $held = $candidate->careerEntries->where('type', 'certificate')->pluck('data')->filter(static fn (array $data) =>
                isset($data['certification_id']) && ($data['issued_at'] ?? $today) <= $today
                && (($data['does_not_expire'] ?? false) || ($data['expires_at'] ?? $today) >= $today))
                ->pluck('certification_id')->flip()->all();
            foreach (['required', 'preferred'] as $priority) {
                $requested = array_intersect_key($available, array_flip($form[$priority.'_certification_ids'] ?? []));
                if ($requested) {
                    $matched = array_values(array_intersect_key($requested, $held));
                    $criteria[$priority.'_certifications'] = [
                        'score' => $held === [] ? null : count($matched) / count($requested),
                        'matched' => $matched, 'listed' => array_values($requested),
                    ];
                }
            }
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

        $percent = $measured === [] ? null : (int) round(100 * array_sum($measured) / count($measured));
        // A matched sector is a weak signal on its own. Keep the binary evidence for this criterion intact.
        if ($target?->kind === 'categories' && count($measured) === 1 && ($criteria['occupation']['score'] ?? null) === 1) {
            $percent = 25;
        }

        return [
            'percent' => $percent,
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
