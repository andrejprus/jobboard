<?php

namespace App\Actions\Jobs;

use App\Models\Jobs\JobListing;
use App\Rules\Jobs\JobFormValidation;
use App\Rules\Jobs\JobOccupationRules;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class WriteJobOccupation
{
    private const PRIORITIES = ['required_skill_ids', 'preferred_skill_ids'];

    /**
     * Called inside the job write transaction. Merge only the submitted fields. The
     * historical flat list can replace skills without escalating existing preferences.
     *
     * @return array{attached:array, detached:array, updated:array}|null
     */
    public function run(JobListing $job, array $selection, ?array $skills, bool $changedCategory = false): ?array
    {
        if (! $selection && ! $changedCategory && $skills === null) {
            return null;
        }
        $details = $job->jobFormDetails()->lockForUpdate()->first();
        if (! $details && ! $selection) {
            return $skills === null ? null : $job->skills()->sync($skills);
        }
        $previous = $details->data ?? [];
        $updated = JobOccupationRules::merge(
            $previous + ['category_id' => $changedCategory ? null : $job->category_id],
            ['category_id' => $job->category_id, ...$selection], prefix: '',
        );
        if (Arr::only($selection, self::PRIORITIES) !== []) {
            JobFormValidation::assertSkillLists($updated, '');
            $chosen = [...($updated['required_skill_ids'] ?? []), ...($updated['preferred_skill_ids'] ?? [])];
            if ($skills !== null && (array_diff($skills, $chosen) || array_diff($chosen, $skills))) {
                throw ValidationException::withMessages(['skills' => __('jobboard_validation.skill_priorities')]);
            }
            $skills = $chosen;
        } elseif ($skills !== null && Arr::only($previous, self::PRIORITIES) !== []) {
            $required = array_values(array_intersect($previous['required_skill_ids'] ?? [], $skills));
            $updated['required_skill_ids'] = $required;
            $updated['preferred_skill_ids'] = array_values(array_map('intval', array_diff($skills, $required)));
        }

        $changes = $skills === null ? null : $job->skills()->sync($skills);
        $details ??= $job->jobFormDetails()->make();
        $details->fill(['data' => $updated])->save();

        return $changes;
    }
}
