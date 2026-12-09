<?php

namespace App\Queries\Notifications;

use App\Models\Notifications\ResumeAlert;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Collection;

final class ResumeAlerts
{
    /** @return Collection<int, ResumeAlert> */
    public function for(User $actor): Collection
    {
        return $actor->resumeAlerts()->latest()->latest('id')->get();
    }
}
