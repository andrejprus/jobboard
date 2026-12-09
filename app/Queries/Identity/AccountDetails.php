<?php

namespace App\Queries\Identity;

use App\Models\Users\User;

final class AccountDetails
{
    public function legacy(User $user): User
    {
        return $user->load(['company', 'skills']);
    }
}
