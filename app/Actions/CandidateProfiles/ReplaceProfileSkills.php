<?php

namespace App\Actions\CandidateProfiles;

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
            // Older detailed records can store the skill ID as a JSON string.
            $user->careerEntries()->where('type', 'skill')
                ->whereNotIn(DB::raw("CAST(json_extract(data, '$.skill_id') AS INTEGER)"), $skillIds)
                ->delete();

            return $user->skills()->orderBy('skills.name')->limit(count($skillIds))->get(['skills.id', 'skills.name']);
        }, attempts: 3);
    }
}
