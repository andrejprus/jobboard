<?php

namespace App\Filters\CandidateMatching;

use App\Services\CandidateProfiles\WorkPreferences;
use App\Support\MinorUnits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class DirectoryPreferenceFilters
{
    /** Apply explicit employer filters to the profile already gated by candidate visibility. */
    public static function apply(Builder $candidates, array $filters): void
    {
        if (! isset($filters['relocate']) && ! isset($filters['work_format'])
            && ! isset($filters['available_by']) && ! isset($filters['salary_max']) && ! isset($filters['employment_type_id'])) {
            return;
        }

        $modes = isset($filters['work_format']) ? self::workModeAliases($filters['work_format']) : [];
        $candidates->whereHas('careerProfile', function (Builder $profile) use ($filters, $modes): void {
            if (isset($filters['relocate'])) {
                $relocate = self::value('willing_to_relocate', 'relocate');
                $profile->whereRaw("$relocate = ?", [(int) (bool) $filters['relocate']]);
            }
            if ($modes !== []) {
                $workModes = self::value('preferred_work_modes', 'work_formats');
                $values = implode(', ', array_fill(0, count($modes), '?'));
                $profile->whereRaw("exists (select 1 from json_each($workModes) where lower(json_each.value) in ($values))", $modes);
            }
            if (isset($filters['available_by'])) {
                $available = self::value('availability_date', 'available_from');
                $profile->whereRaw("$available <= ?", [$filters['available_by']]);
            }
            if (isset($filters['employment_type_id'])) {
                $employmentTypes = self::value('preferred_employment_types', 'job_type_ids');
                $profile->whereRaw("exists (select 1 from json_each($employmentTypes) where CAST(json_each.value AS INTEGER) = ?)", [(int) $filters['employment_type_id']]);
            }
            if (isset($filters['salary_max'])) {
                $budget = MinorUnits::of($filters['salary_max'], $filters['currency'] ?? null);
                if ($budget === null) {
                    $profile->whereRaw('0 = 1');

                    return;
                }
                $currency = self::value('expected_salary_currency', 'currency');
                $period = self::value('expected_salary_period', 'salary_period');
                $canonical = $filters['salary_period'] ?? 'monthly';
                $profile->whereRaw("upper($currency) = ?", [strtoupper($filters['currency'])])
                    ->whereRaw("$period in (?, ?)", [$canonical, array_search($canonical, WorkPreferences::LEGACY_PERIODS, true)])
                    ->where('candidate_profiles.expected_salary_min_minor', '<=', $budget);
            }
        });
    }

    private static function workModeAliases(string $input): array
    {
        $mode = mb_strtolower(trim($input));
        $reference = DB::table('reference_entries')->where(['kind' => 'work_formats', 'active' => true])
            ->where(fn ($query) => $query->whereRaw('lower(code) = ?', [$mode])->orWhereRaw('lower(name) = ?', [$mode]))
            ->first(['code', 'name']);

        return $reference
            ? array_values(array_unique([$mode, mb_strtolower($reference->code), mb_strtolower($reference->name)]))
            : [$mode];
    }

    private static function value(string $current, string $legacy): string
    {
        $currentPath = "'$.job_preferences.$current'";
        $legacyPath = "'$.preferences.$legacy'";

        return "(case when json_type(data, $currentPath) is not null then json_extract(data, $currentPath) else json_extract(data, $legacyPath) end)";
    }
}
