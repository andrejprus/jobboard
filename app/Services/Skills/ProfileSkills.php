<?php

namespace App\Services\Skills;

use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Users\User;
use App\Rules\Skills\UniqueCandidateSkill;

final class ProfileSkills
{
    public static function setIdentity(ProfileEntry $entry, array &$data): void
    {
        $id = (int) $data['skill_id'];
        $data['skill_id'] = $id;
        $entry->unique_key = (string) $id;
        UniqueCandidateSkill::assert($entry->user_id, $id, $entry->exists ? $entry->id : null);
    }

    public static function detachUnused(User $user, int $skill): void
    {
        if (! UniqueCandidateSkill::present($user->id, $skill)) {
            $user->skills()->detach($skill);
        }
    }
}
