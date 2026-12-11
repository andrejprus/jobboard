<?php

namespace App\Filters\CandidateMatching;

use App\Models\JobCategories\ReferenceEntry;
use App\Models\Users\User;
use App\Services\CandidateProfiles\WorkPreferences;
use App\Support\MinorUnits;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class DirectoryPreferenceFilters
{
    /** @param Builder<User> $candidates */
    public static function apply(Builder $candidates, array $filters): void
    {
        if (! isset($filters['relocate']) && ! isset($filters['work_format'])
            && ! isset($filters['available_by']) && ! isset($filters['salary_max']) && ! isset($filters['employment_type_id'])) {
            return;
        }

        $modes = isset($filters['work_format']) ? self::workModeAliases($filters['work_format']) : [];
        $candidates->whereHas('careerProfile', function (Builder $profile) use ($filters, $modes): void {
            if (isset($filters['relocate'])) {
                self::wherePreference($profile, 'willing_to_relocate', 'relocate',
                    static fn (Builder $values, string $field) => $values->where($field, (bool) $filters['relocate']));
            }
            if ($modes !== []) {
                $profile->where(static function (Builder $values) use ($modes): void {
                    foreach ($modes as $mode) {
                        $values->orWhereJsonContains('directory_work_modes', $mode);
                    }
                });
            }
            if (isset($filters['available_by'])) {
                self::wherePreference($profile, 'availability_date', 'available_from',
                    static fn (Builder $values, string $field) => $values->where($field, '<=', $filters['available_by']));
            }
            if (isset($filters['employment_type_id'])) {
                $profile->whereJsonContains('directory_employment_types', (int) $filters['employment_type_id']);
            }
            if (isset($filters['salary_max'])) {
                $budget = MinorUnits::of($filters['salary_max'], $filters['currency'] ?? null);
                if ($budget === null) {
                    $profile->whereKey([]);

                    return;
                }
                $canonical = $filters['salary_period'] ?? 'monthly';
                $periods = array_filter([$canonical, array_search($canonical, WorkPreferences::LEGACY_PERIODS, true)], is_string(...));
                self::wherePreference($profile, 'expected_salary_currency', 'currency',
                    static fn (Builder $values, string $field) => $values->whereLike($field, strtoupper($filters['currency'])));
                self::wherePreference($profile, 'expected_salary_period', 'salary_period',
                    static fn (Builder $values, string $field) => $values->whereIn($field, $periods));
                $profile->where('expected_salary_min_minor', '<=', $budget);
            }
        });
    }

    private static function workModeAliases(string $input): array
    {
        $mode = mb_strtolower(trim($input));
        $reference = ReferenceEntry::query()->where(['kind' => 'work_formats', 'active' => true])
            ->select(['id', 'code', 'name'])->lazyById(64)
            ->first(static fn (ReferenceEntry $entry): bool => mb_strtolower($entry->code) === $mode || mb_strtolower($entry->name) === $mode);

        return $reference
            ? array_values(array_unique([$mode, mb_strtolower($reference->code), mb_strtolower($reference->name)]))
            : [$mode];
    }

    /**
     * An explicit current null clears the saved legacy preference.
     *
     * @template ProfileModel of Model
     *
     * @param  Builder<ProfileModel>  $profile
     * @param  Closure(Builder<ProfileModel>, string): Builder<ProfileModel>  $match
     */
    private static function wherePreference(Builder $profile, string $current, string $legacy, Closure $match): void
    {
        $currentPath = 'data->job_preferences->'.$current;
        $legacyPath = 'data->preferences->'.$legacy;

        $profile->where(static fn (Builder $values) => $values
            ->where(static fn (Builder $stored) => $match($stored->whereJsonContainsKey($currentPath), $currentPath))
            ->orWhere(static fn (Builder $old) => $match($old->whereJsonDoesntContainKey($currentPath), $legacyPath)));
    }
}
