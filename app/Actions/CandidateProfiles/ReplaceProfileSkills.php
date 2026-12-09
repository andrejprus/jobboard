<?php

namespace App\Actions\CandidateProfiles;

use App\Models\Users\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class ReplaceProfileSkills
{
    public function __invoke(User $user, array $skillIds): Collection
    {
        return DB::transaction(function () use ($user, $skillIds) {
            $user->skills()->sync($skillIds);

            return $user->skills()->orderBy('skills.name')->limit(count($skillIds))->get(['skills.id', 'skills.name']);
        }, attempts: 3);
    }
}
