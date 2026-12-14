<?php

namespace App\Actions\Users;

use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Users\UserAdministration;
use Illuminate\Support\Facades\Gate;

final readonly class RenameManagedUser
{
    public function __construct(private UserAdministration $administration, private AuditLogger $audit) {}

    public function handle(User $actor, User $target, string $firstName, string $lastName): void
    {
        $this->administration->withTarget($actor, $target, function (User $account) use ($actor, $firstName, $lastName): void {
            abort_if($account->isAdmin(), 403);
            Gate::forUser($actor->fresh())->authorize('admin.users.roles');

            $parts = ['first_name' => $firstName, 'last_name' => $lastName];
            $account->forceFill([...$parts, 'name' => $firstName.' '.$lastName]);
            $profile = $account->careerProfile()->lockForUpdate()->first();
            if ($profile !== null) {
                $profile->data = array_replace($profile->data ?? [], $parts);
            }
            if (! $account->isDirty() && ! $profile?->isDirty()) {
                return;
            }

            $account->save();
            $profile?->save();
            $this->audit->record('user.renamed', $account, ['fields' => array_keys($parts)]);
        });
    }
}
