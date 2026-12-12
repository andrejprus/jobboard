<?php

namespace App\Queries\Avatars;

use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;

final class DemoAvatarAccounts
{
    /** @return Builder<User> */
    public static function eligible(): Builder
    {
        return User::query()->where('is_demo', true)->whereNull('account_deleted_at')
            ->whereDoesntHave('careerProfile', static fn (Builder $profile) => $profile->where(
                static fn (Builder $hasPhoto) => $hasPhoto->whereNotNull('data->avatar_path')->orWhereNotNull('data->avatar'),
            ));
    }
}
