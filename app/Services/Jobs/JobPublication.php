<?php

namespace App\Services\Jobs;

use App\Enums\Jobs\JobStatus;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Settings\PlatformSetting;
use Illuminate\Support\Facades\DB;

final class JobPublication
{
    public static function assertAllowed(Company $company, ?int $except = null): void
    {
        // Publication of different vacancies competes for the same company quota.
        Company::query()->lockForUpdate()->findOrFail($company->id);
        abort_if(DB::table('company_admin_reviews')->where('company_id', $company->id)->where('publishing_restricted', true)->exists(), 403, __('jobboard_messages.job_publication_restricted'));
        $limit = (int) PlatformSetting::get('max_active_jobs_per_employer', 0);
        abort_if($limit > 0 && $company->jobs()->available()->when($except, fn ($jobs) => $jobs->whereKeyNot($except))->count() >= $limit, 422, __('jobboard_validation.active_jobs_limit'));
    }

    public static function publish(JobListing $job): void
    {
        abort_if($job->archived_at !== null, 422, __('jobboard_validation.job_archive_copy'));
        abort_if($job->expires_at?->isPast() === true, 422, __('jobboard_validation.job_extend_before_publication'));
        self::assertAllowed($job->company, $job->id);
        $job->fill([
            'status' => JobStatus::Active->value, 'is_draft' => false, 'published_at' => $job->published_at ?? now(),
            'closed_at' => null, 'paused_at' => null,
        ]);
    }
}
