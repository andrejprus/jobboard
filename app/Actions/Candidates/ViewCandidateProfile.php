<?php

namespace App\Actions\Candidates;

use App\Enums\Notifications\CandidateActivityKind;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Queries\Candidates\CandidateDirectory;
use App\Queries\Candidates\CandidateWorkspace;
use App\Services\Notifications\CandidateActivity;
use App\Services\Recruitment\RecruitmentScope;

final class ViewCandidateProfile
{
    public function __construct(private readonly CandidateDirectory $directory) {}

    public function __invoke(User $actor, Company $company, int $candidate): User
    {
        $profile = $this->directory->details($company, $candidate, $actor);
        $profile->setAttribute('is_favorite', CandidateWorkspace::favorites(new RecruitmentScope($company, $actor))
            ->where('candidate_id', $candidate)->exists());
        CandidateActivity::record($profile, CandidateActivityKind::ProfileView, $actor, $company, $profile->id);

        return $profile;
    }
}
