<?php

namespace App\Actions\Resumes;

use App\Enums\Notifications\CandidateActivityKind;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\Resumes\ResumeGrant;
use App\Models\Resumes\ResumeVersion;
use App\Models\Users\User;
use App\Queries\Resumes\CandidateResumes;
use App\Services\Notifications\CandidateActivity;
use App\Services\Settings\CandidateVisibility;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageResumeGrant
{
    public function __construct(private readonly CandidateResumes $resumes) {}

    public function grant(int $userId, int $id, int $companyId, int $versionId, array $hiddenCompanyIds): ResumeGrant
    {
        if (in_array($companyId, $hiddenCompanyIds, true)) {
            throw ValidationException::withMessages(['company_id' => __('career_validation.resume_hidden_company')]);
        }

        return DB::transaction(function () use ($userId, $companyId, $versionId, $id) {
            $resume = $this->resumes->owned($userId, $id);
            $company = Company::findOrFail($companyId);
            $candidate = CandidateVisibility::withoutHiddenCompany(User::query()->whereKey($userId), $company);
            ApiProblem::unless(CandidateVisibility::whereField($candidate, 'resume', $company)->exists(), 409, 'career_validation.resume_not_shareable');
            ApiProblem::unless($resume->visibility->isShareable(), 409, 'career_validation.resume_not_shareable');
            $version = $resume->versions()->findOrFail($versionId);

            return ResumeGrant::query()->firstOrCreate([
                'resume_version_id' => $version->id, 'company_id' => $companyId,
            ]);
        }, attempts: 3);
    }

    public function revoke(int $userId, int $id, int $grant): void
    {
        $this->resumes->owned($userId, $id)->grants()->findOrFail($grant)->delete();
    }

    public function recordAccess(User $actor, Company $company, ResumeVersion $version, bool $preview): void
    {
        CandidateActivity::record($version->resume->owner, $preview ? CandidateActivityKind::ResumeView : CandidateActivityKind::ResumeDownload, $actor, $company, $version->id);
    }
}
