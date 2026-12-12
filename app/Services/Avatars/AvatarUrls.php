<?php

namespace App\Services\Avatars;

use App\Models\Users\User;

final class AvatarUrls
{
    public const CONTACT_COLUMNS = 'id,name,role,is_admin,is_demo,avatar_asset_id';

    public static function identity(User $user, array $fields = ['id', 'name']): array
    {
        $avatar = self::contact($user);

        return $user->only($fields) + ($avatar === null ? [] : ['avatar_url' => $avatar]);
    }

    public static function account(User $user): ?string
    {
        if (! ($user->is_demo && $user->avatar_asset_id) && ! $user->getAttribute('has_profile_photo')) {
            return null;
        }

        return route('auth.avatar', [], false);
    }

    public static function contact(?User $user): ?string
    {
        return $user?->avatar_asset_id && $user->is_demo && ! $user->isSeeker()
            ? route('auth.avatars.show', ['user' => $user->id], false)
            : null;
    }

    public static function companyCandidate(int $candidateId, int $companyId): string
    {
        return route('audience.employer.candidate-avatar', ['candidate' => $candidateId, 'company_id' => $companyId], false);
    }
}
