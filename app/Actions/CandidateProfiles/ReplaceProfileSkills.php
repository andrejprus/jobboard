<?php

namespace App\Actions\CandidateProfiles;

use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class ReplaceProfileSkills
{
    public function __invoke(User $user, array $skillIds): Collection
    {
        $skillIds = array_map(intval(...), $skillIds);

        return DB::transaction(function () use ($user, $skillIds) {
            $user->skills()->sync($skillIds);
            $details = $user->careerEntries()->where('type', 'skill');
            if ($skillIds === []) {
                $details->delete();
            } else {
                $keep = array_fill_keys($skillIds, true);
                (clone $details)->whereNotNull('data->skill_id')->select(['id', 'data->skill_id as stored_skill_id'])
                    ->chunkById(100, static function ($entries) use ($details, $keep): void {
                        $remove = $entries->reject(static fn (ProfileEntry $entry): bool => isset($keep[(int) $entry->getAttribute('stored_skill_id')]));
                        if ($remove->isNotEmpty()) {
                            (clone $details)->whereKey($remove->modelKeys())->delete();
                        }
                    });
            }

            return $user->skills()->orderBy((new Skill)->qualifyColumn('name'))->limit(count($skillIds))->get([(new Skill)->qualifyColumn('id'), (new Skill)->qualifyColumn('name')]);
        }, attempts: 3);
    }
}
