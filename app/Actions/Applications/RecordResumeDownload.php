<?php

namespace App\Actions\Applications;

use App\Enums\Notifications\CandidateActivityKind;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\CandidateActivity;

final readonly class RecordResumeDownload
{
    public function __construct(private AuditLogger $audit) {}

    public function forEmployer(Application $application, User $actor, Company $company): void
    {
        CandidateActivity::record($application->user, CandidateActivityKind::ResumeDownload, $actor, $company, $application->resume_version_id);
    }

    public function forAdmin(Application $application, string $justification): void
    {
        $this->audit->recordSensitive('applications.resume.downloaded', $application, $justification);
    }
}
