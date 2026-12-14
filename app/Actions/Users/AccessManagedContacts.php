<?php

namespace App\Actions\Users;

use App\Data\Users\ManagedAccountFields;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

final readonly class AccessManagedContacts
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(User $actor, User $account, string $justification): array
    {
        $permissions = Gate::forUser($actor);
        $permissions->authorize('admin.users');
        $permissions->authorize('admin.users.roles');
        $permissions->authorize('admin.pii');
        abort_unless($account->isSeeker() && $account->account_deleted_at === null, 404);

        $data = $account->careerProfile()->value('data') ?? [];
        $this->audit->recordSensitive('candidate.contacts_accessed', $account, $justification);

        return Arr::only($data, ManagedAccountFields::CONTACTS);
    }
}
