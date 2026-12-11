<?php

namespace App\Support\Identity;

use App\Filters\BooleanSearch;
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
        return BooleanSearch::whereCaseInsensitiveEquals(User::query(), 'email', self::normalize($email))
            ->withExists(['ownIdentity as email_exact_match' => static fn (Builder $matches) => $matches->where('email', $email)])
            ->orderByDesc('email_exact_match')->orderBy('id');
    }
}
