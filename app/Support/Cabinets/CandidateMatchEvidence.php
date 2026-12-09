<?php

namespace App\Support\Cabinets;

use App\Models\JobListing;
use App\Models\User;

final class CandidateMatchEvidence
{
    private const LANGUAGE_LEVELS = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native'];

    public static function calculate(JobListing $job, User $candidate): array
    {
        $profile = $candidate->careerProfile?->data ?? [];
        $preferences = $profile['preferences'] ?? [];
        $requirements = $job->matching_requirements ?? [];
        $criteria = [];

        if ($job->skills->isNotEmpty()) {
            $matched = $candidate->skills->intersect($job->skills)->pluck('name')->values()->all();
            $criteria['skills'] = [
                'score' => $candidate->skills->isEmpty() ? null : count($matched) / $job->skills->count(),
                'matched' => $matched,
                'listed' => $job->skills->pluck('name')->values()->all(),
            ];
        }
        foreach ([
            'experience' => ['minimum_experience_years', $profile['experience_years'] ?? null, '>='],
            'salary' => ['maximum_salary', self::comparableSalary($preferences, $requirements), '<='],
        ] as $key => [$field, $observed, $comparison]) {
            if (isset($requirements[$field])) {
                $criteria[$key] = [
                    'score' => $observed === null ? null : (int) ($comparison === '>=' ? $observed >= $requirements[$field] : $observed <= $requirements[$field]),
                    'observed' => $observed,
                    'required' => $requirements[$field],
                ];
            }
        }
        if (! empty($requirements['work_format'])) {
            $criteria['work_format'] = self::compareList($preferences['work_formats'] ?? [], $requirements['work_format']);
        }
        if ($job->country !== null || $job->city !== null) {
            $place = $job->city ?? $job->country;
            $preferred = $job->city ? ($preferences['cities'] ?? []) : ($preferences['countries'] ?? []);
            $criteria['location'] = self::compareList($preferred, $place);
        }
        if (! empty($requirements['education_level'])) {
            $levels = $candidate->careerEntries->where('type', 'education')->pluck('data.education_level')->filter()->all();
            $criteria['education'] = self::compareList($levels, $requirements['education_level']);
        }
        if (! empty($requirements['language']) && ! empty($requirements['language_level'])) {
            $level = $candidate->careerEntries->where('type', 'language')
                ->first(fn ($entry) => strcasecmp($entry->data['language'], $requirements['language']) === 0)?->data['proficiency'];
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

    private static function comparableSalary(array $preferences, array $requirements): int|float|null
    {
        if (strtoupper($preferences['currency'] ?? '') !== strtoupper($requirements['salary_currency'] ?? '')
            || ($preferences['salary_period'] ?? '') !== ($requirements['salary_period'] ?? '')) {
            return null;
        }
        $minimum = $preferences['minimum_salary'] ?? null;

        return is_numeric($minimum) ? (float) $minimum : null;
    }

    private static function compareList(array $observed, string $required): array
    {
        $comparable = array_map(fn ($value) => mb_strtolower($value), $observed);

        return [
            'score' => $observed === [] ? null : (int) in_array(mb_strtolower($required), $comparable, true),
            'observed' => $observed,
            'required' => $required,
        ];
    }
}
