<?php

namespace App\Services\Users;

use App\Enums\Identity\AdminLevel;
use App\Exceptions\ApiProblem;
use App\Models\Users\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class UserAdministration
{
    /** @param Closure(User): void $operation */
    public function withTarget(
        User $actor,
        User $target,
        Closure $operation,
        bool $changesRole = false,
        bool $allowsSelf = false,
    ): void {
        DB::transaction(function () use ($actor, $target, $operation, $changesRole, $allowsSelf): void {
            $administrator = User::query()->findOrFail($actor->id);
            $account = User::query()->lockForUpdate()->findOrFail($target->id);

            abort_if($administrator->isBlocked(), 403);
            Gate::forUser($administrator)->authorize('admin.users');
            if ($changesRole || $account->isAdmin()) {
                Gate::forUser($administrator)->authorize('admin.users.roles');
            }
            abort_if(! $allowsSelf && $administrator->is($account), 403);
            ApiProblem::when($account->account_deleted_at !== null, 409, 'admin_validation.account_deleted');

            $operation($account);
        }, attempts: 3);
    }

    public function requireAnotherActiveOwner(User $target): void
    {
        if (! $target->isAdmin() || $target->admin_level !== AdminLevel::Owner) {
            return;
        }

        $anotherOwner = User::query()->where('is_admin', true)->where('admin_level', AdminLevel::Owner->value)
            ->whereNull('blocked_at')->whereKeyNot($target->id)->exists();

        ApiProblem::unless($anotherOwner, 409, 'admin_validation.active_owner_required');
    }
}
