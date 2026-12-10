<?php

namespace App\Enums\Identity;

/**
 * The three audiences ("cabinets") of the platform. Authorization uses `User::cabinetType()`,
 * and `User::cabinet()` exposes its backed value to existing clients.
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
        return $role === null ? null : UserRole::tryFrom($role)?->cabinet();
    }
}
