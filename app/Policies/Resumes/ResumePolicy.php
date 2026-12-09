<?php

namespace App\Policies\Resumes;

use App\Models\Resumes\Resume;
use App\Models\Users\User;

class ResumePolicy
{
    public function manage(User $user, Resume $resume): bool
    {
        return $user->can('resumes.own') && (int) $resume->user_id === (int) $user->id;
    }
}
