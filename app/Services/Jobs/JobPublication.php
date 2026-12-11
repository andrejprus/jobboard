<?php

namespace App\Services\Jobs;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Jobs\JobStatus;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Settings\PlatformSetting;

final class JobPublication
{
    public static function assertAllowed(Company $company, ?int $except = null): void
    {
        // Publication of different vacancies competes for the same company quota.
        $company = Company::query()->lockForUpdate()->findOrFail($company->id);
        ApiProblem::when(self::isRestricted($company), 403, 'jobboard_messages.job_publication_restricted');
        ApiProblem::when(self::atLimit($company, $except), 422, 'jobboard_validation.active_jobs_limit');
    }

    public static function canPublishAnother(Company $company): bool
    {
        return ! self::isRestricted($company) && ! self::atLimit($company);
    }

    private static function isRestricted(Company $company): bool
    {
        return $company->company_status !== CompanyStatus::Active || $company->adminReview()->where('publishing_restricted', true)->exists();
    }

    private static function atLimit(Company $company, ?int $except = null): bool
    {
        $limit = (int) PlatformSetting::get('max_active_jobs_per_employer', 0);

        return $limit > 0 && $company->jobs()->available()->when($except, fn ($jobs) => $jobs->whereKeyNot($except))->count() >= $limit;
    }

    public static function publish(JobListing $job): void
    {
        ApiProblem::when($job->archived_at !== null, 422, 'jobboard_validation.job_archive_copy');
        ApiProblem::when($job->expires_at?->isPast() === true, 422, 'jobboard_validation.job_extend_before_publication');
        self::assertAllowed($job->company, $job->id);
        $job->fill([
            'status' => JobStatus::Active, 'is_draft' => false, 'published_at' => $job->published_at ?? now(),
            'closed_at' => null, 'paused_at' => null,
        ]);
    }
}
