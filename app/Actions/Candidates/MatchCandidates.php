<?php

namespace App\Actions\Candidates;

use App\Data\Candidates\CandidateMatches;
use App\Models\Users\User;
use App\Queries\Candidates\CandidateDirectory;
use App\Services\CompanyTeams\CompanyAccess;

final readonly class MatchCandidates
{
    public function __construct(private CandidateDirectory $directory) {}

    public function handle(User $actor, string $jobId, ?int $companyId, int $page): ?CandidateMatches
    {
        $job = $this->directory->job($jobId, withRequirements: true);
        abort_if($companyId !== null && $companyId !== (int) $job->company_id, 403);

        $company = $job->company ?? CompanyAccess::resolve($actor, $companyId);
        if (! $company || ! CompanyAccess::allows($actor, $company, CompanyAccess::CANDIDATES_SEARCH, $job->id)
            || ! CompanyAccess::allows($actor, $company, CompanyAccess::JOBS_VIEW, $job->id)) {
            return null;
        }

        return new CandidateMatches($company, $job, $this->directory->matching($company, $job, $page));
    }
}
