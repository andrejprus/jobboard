<?php

namespace App\Policies\Messaging;

use App\Models\Messaging\Conversation;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;

class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        if ($user->isBlocked() || ! $conversation->hasParticipant($user)) {
            return false;
        }
        if ($user->isSeeker()) {
            return (int) $conversation->seeker_id === (int) $user->id;
        }
        if (! $user->isEmployer() || (int) $conversation->employer_id !== (int) $user->id) {
            return false;
        }

        $job = $conversation->jobListing;
        if ($job !== null && $conversation->company_id !== null && (int) $job->company_id !== (int) $conversation->company_id) {
            return false;
        }
        $company = $job?->company ?? $conversation->company;
        if ($company === null) {
            return $job === null && ! $conversation->company_bound;
        }
        if (CompanyAccess::isOwner($user, $company)) {
            return true;
        }

        return $job !== null
            ? CompanyAccess::allows($user, $company, CompanyAccess::JOBS_VIEW, $job->id)
            : CompanyAccess::allows($user, $company, CompanyAccess::CANDIDATES_SEARCH);
    }
}
