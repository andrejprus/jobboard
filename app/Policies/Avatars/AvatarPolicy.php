<?php

namespace App\Policies\Avatars;

use App\Models\Users\User;

final class AvatarPolicy
{
    public function assign(User $actor, User $target): bool
    {
        return $actor->can('admin.avatar-media')
            && (! $target->isAdmin() || $this->manageAdministrators($actor))
            && $target->account_deleted_at === null;
    }

    public function manageAdministrators(User $actor): bool
    {
        return $actor->can('admin.users.roles');
    }
}
