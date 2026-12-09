<?php

namespace App\Support\Identity;

use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class AccountEmail
{
    public static function normalize(string $email): string
    {
        return Str::lower(trim($email));
    }

    /** @return Builder<User> */
    public static function query(string $email): Builder
    {
        // Prefer an exact stored spelling if legacy accounts differ only in case.
        return User::query()->whereRaw('LOWER(email) = ?', [self::normalize($email)])
            ->orderByRaw('CASE WHEN email = ? THEN 0 ELSE 1 END', [$email])->orderBy('id');
    }
}
