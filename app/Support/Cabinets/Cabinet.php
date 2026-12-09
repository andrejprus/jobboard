<?php

namespace App\Support\Cabinets;

/**
 * The three audiences ("cabinets") of the platform. `User::cabinet()` returns one of these values and is
 * the single source of truth for authorization; never decide access from `users.role` alone.
 */
enum Cabinet: string
{
    case Candidate = 'candidate';
    case Employer = 'employer';
    case Admin = 'admin';

    /**
     * The cabinet of a stored `users.role` value (`seeker` is the legacy name of the candidate cabinet).
     * Admins are not derived from the role: they are flagged by `users.is_admin`.
     */
    public static function forRole(?string $role): ?self
    {
        return match ($role) {
            'seeker' => self::Candidate,
            'employer' => self::Employer,
            default => null,
        };
    }
}
