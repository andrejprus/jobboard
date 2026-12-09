<?php

namespace App\Rules\Skills;

use App\Models\CandidateProfiles\ProfileEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class UniqueCandidateSkill
{
    public static function assert(int $userId, int $skillId, ?int $entryId): void
    {
        if (self::present($userId, $skillId, $entryId)) {
            throw ValidationException::withMessages(['skill_id' => __('career_validation.duplicate_skill')]);
        }
    }

    public static function present(int $userId, int $skillId, ?int $except = null): bool
    {
        return ProfileEntry::query()
            ->where('user_id', $userId)->where('type', 'skill')
            ->when($except !== null, fn (Builder $query) => $query->whereKeyNot($except))
            ->whereRaw("CAST(json_extract(data, '$.skill_id') AS INTEGER) = ?", [$skillId])
            ->exists();
    }
}
