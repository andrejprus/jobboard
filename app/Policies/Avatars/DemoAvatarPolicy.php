<?php

namespace App\Policies\Avatars;

use App\Models\Users\User;

final class DemoAvatarPolicy
{
    public function assign(User $actor, User $target): bool
    {
        return $actor->can('admin.avatar-media')
            && $target->is_demo
            && (! $target->isAdmin() || $this->manageDemoAdministrators($actor))
            && $target->account_deleted_at === null;
    }

    public function manageDemoAdministrators(User $actor): bool
    {
        return $actor->can('admin.users.roles');
    }
}
