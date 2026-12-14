<?php

namespace App\Services\Jobs;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Jobs\JobStatus;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;

final class JobPublication
{
    public static function assertAllowed(Company $company): void
    {
        $company = Company::query()->lockForUpdate()->findOrFail($company->id);
        ApiProblem::when(self::isRestricted($company), 403, 'jobboard_messages.job_publication_restricted');
    }

    public static function canPublishAnother(Company $company): bool
    {
        return ! self::isRestricted($company);
    }

    private static function isRestricted(Company $company): bool
    {
        return $company->company_status !== CompanyStatus::Active || $company->adminReview()->where('publishing_restricted', true)->exists();
    }

    public static function publish(JobListing $job): void
    {
        ApiProblem::when($job->archived_at !== null, 422, 'jobboard_validation.job_archive_copy');
        ApiProblem::when($job->expires_at?->isPast() === true, 422, 'jobboard_validation.job_extend_before_publication');
        self::assertAllowed($job->company);
        $job->fill([
            'status' => JobStatus::Active, 'is_draft' => false, 'published_at' => $job->published_at ?? now(),
            'closed_at' => null, 'paused_at' => null,
        ]);
    }
}
