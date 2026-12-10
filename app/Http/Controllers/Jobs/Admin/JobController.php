<?php

namespace App\Http\Controllers\Jobs\Admin;

use App\Actions\Jobs\ModerateJob;
use App\Enums\Jobs\JobModerationDecision;
use App\Http\Requests\Jobs\SearchAdminJobsRequest;
use App\Http\Requests\Moderation\ModerateJobRequest;
use App\Http\Resources\Jobs\Admin\JobAdminDetailsResource;
use App\Http\Resources\Jobs\Admin\JobAdminResource;
use App\Models\Jobs\JobListing;
use App\Queries\Jobs\AdminJobs;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class JobController
{
    public function index(SearchAdminJobsRequest $request, AdminJobs $jobs): AnonymousResourceCollection
    {
        $filters = $request->validated();

        return JobAdminResource::collection($jobs->page($filters, $request->pageSize())->appends($filters));
    }

    public function show(JobListing $job, AdminJobs $jobs): JobAdminDetailsResource
    {
        return new JobAdminDetailsResource($jobs->details($job));
    }

    public function update(ModerateJobRequest $request, JobListing $job, ModerateJob $moderate, AdminJobs $jobs): JobAdminDetailsResource
    {
        $moderate->handle($request->user(), $job, JobModerationDecision::from($request->validated('action')), $request->validated('note'));

        return $this->show($job, $jobs);
    }
}
