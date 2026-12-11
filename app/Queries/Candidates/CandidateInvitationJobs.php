<?php

namespace App\Queries\Candidates;

use App\Models\Jobs\JobListing;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Messaging\ChatBlocks;
use App\Services\Recruitment\RecruitmentScope;
use App\Services\Settings\CandidateVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class CandidateInvitationJobs
{
    public function canInvite(RecruitmentScope $scope): bool
    {
        return $scope->can(CompanyAccess::JOBS_VIEW) && $this->query($scope)->exists();
    }

    /** @return LengthAwarePaginator<int, JobListing> */
    public function forCandidate(RecruitmentScope $scope, int $candidate, int $page): LengthAwarePaginator
    {
        abort_unless(CandidateVisibility::query($scope->company)->whereKey($candidate)->exists(), 404);
        abort_if(ChatBlocks::blockedContacts($scope->actor->id, [$candidate]) !== [], 403, __('jobboard_messages.candidate_contact_forbidden'));

        return $this->query($scope)->orderBy('title')->orderBy('id')->paginate(25, ['id', 'title'], page: $page);
    }

    /** @return Builder<JobListing> */
    private function query(RecruitmentScope $scope): Builder
    {
        return $scope->jobs()->acceptsInternalApplications();
    }
}
