<?php

namespace App\Support\Cabinets;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Reads config/cabinets.php: who holds which ability, the Gates for every ability and the user payload
 * that `/api/user` and the login/register responses return.
 */
final class Cabinets
{
    /**
     * Define one Gate per ability. Each Gate allows exactly the users whose abilities contain it, so the
     * abilities work as `can:` middleware and with Gate::allows(). Guests are always denied.
     */
    public static function registerGates(): void
    {
        foreach (self::allAbilities() as $ability) {
            Gate::define($ability, fn (User $user) => in_array($ability, self::abilitiesFor($user), true));
        }
    }

    /**
     * Every ability of every cabinet, without duplicates (`messages.own` belongs to two cabinets).
     *
     * @return list<string>
     */
    public static function allAbilities(): array
    {
        $abilities = [];
        foreach (Cabinet::cases() as $cabinet) {
            $abilities = [...$abilities, ...config("cabinets.{$cabinet->value}.abilities", [])];
        }

        return array_values(array_unique($abilities));
    }

    /**
     * The abilities held by the user's cabinet (admins: by admin level).
     *
     * @return list<string>
     */
    public static function abilitiesFor(User $user): array
    {
        $cabinet = Cabinet::tryFrom($user->cabinet());

        return match ($cabinet) {
            null => [],
            Cabinet::Admin => self::levelAbilities($user->admin_level),
            default => config("cabinets.{$cabinet->value}.abilities", []),
        };
    }

    /**
     * The abilities of an admin level; no level (or one removed from the config) holds none.
     *
     * @return list<string>
     */
    public static function levelAbilities(?AdminLevel $level): array
    {
        return $level === null ? [] : config("cabinets.admin.levels.{$level->value}", []);
    }

    /**
     * The `user` object of the API: every attribute the User model serializes plus the cabinet, the admin
     * level and the abilities. For admins `role` reports `admin` (the stored value is only a placeholder).
     *
     * @return array<string, mixed>
     */
    public static function userPayload(User $user): array
    {
        return [
            ...$user->toArray(),
            'role' => $user->isAdmin() ? Cabinet::Admin->value : $user->role,
            'cabinet' => $user->cabinet(),
            'admin_level' => $user->admin_level?->value,
            'abilities' => self::abilitiesFor($user),
        ];
    }
}
