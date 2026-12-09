<?php

namespace App\Actions\Notifications;

use App\Models\Notifications\ResumeAlert;
use App\Models\Users\User;

final class ManageResumeAlerts
{
    public function create(User $actor, array $data): ResumeAlert
    {
        return $actor->resumeAlerts()->create($data);
    }

    public function delete(ResumeAlert $alert): void
    {
        $alert->delete();
    }
}
