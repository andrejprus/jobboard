<?php

namespace App\Policies\Candidate;

use App\Models\Candidate\Resume;
use App\Models\User;

class ResumePolicy
{
    public function manage(User $user, Resume $resume): bool
    {
        return $user->can('resumes.own') && (int) $resume->user_id === (int) $user->id;
    }
}
