<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;
use App\Support\Companies\CompanyAccess;

class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        if (! $conversation->hasParticipant($user)) {
            return false;
        }
        if ($user->isSeeker()) {
            return (int) $conversation->seeker_id === (int) $user->id;
        }
        if (! $user->isEmployer() || (int) $conversation->employer_id !== (int) $user->id) {
            return false;
        }

        $job = $conversation->jobListing;
        $company = $job?->company ?? $conversation->company;

        return $company === null
            || ($job !== null && CompanyAccess::allows($user, $company, CompanyAccess::JOBS_VIEW, $job->id))
            || ($job === null && CompanyAccess::allows($user, $company, CompanyAccess::CANDIDATES_SEARCH));
    }
}
