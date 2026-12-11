<?php

namespace App\Queries\Identity;

use App\Models\Users\User;

final class AccountDetails
{
    public function legacy(User $user): User
    {
        return $this->withPhoto($user->load(['company', 'skills']));
    }

    public function withPhoto(User $user): User
    {
        return $user->loadExists(['careerProfile as has_profile_photo' => fn ($profile) => $profile->whereNotNull('data->avatar_path')]);
    }
}
