<?php

namespace App\Actions\Candidates;

use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Queries\Candidates\CandidateDirectory;
use App\Services\Notifications\CandidateActivity;

final class ViewCandidateProfile
{
    public function __construct(private readonly CandidateDirectory $directory) {}

    public function __invoke(User $actor, Company $company, int $candidate): User
    {
        $profile = $this->directory->details($company, $candidate, $actor);
        CandidateActivity::record($profile, 'profile_view', $actor, $company, $profile->id);

        return $profile;
    }
}
