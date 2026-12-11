<?php

namespace App\Policies\Seo;

use App\Models\Users\User;

final class SeoPolicy
{
    public function manage(User $actor): bool
    {
        return $actor->can('admin.seo');
    }
}
