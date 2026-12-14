<?php

namespace App\Http\Controllers\Jobs\Admin;

use App\Actions\Jobs\CreateAdminJob;
use App\Actions\Jobs\DeleteAdminJob;
use App\Actions\Jobs\ModerateJob;
use App\Actions\Jobs\ReplaceAdminJob;
use App\Enums\Jobs\JobModerationDecision;
use App\Http\Requests\Jobs\SaveAdminJobRequest;
use App\Http\Requests\Jobs\SearchAdminJobsRequest;
use App\Http\Requests\Moderation\ModerateJobRequest;
use App\Http\Resources\Jobs\Admin\JobAdminDetailsResource;
use App\Http\Resources\Jobs\Admin\JobAdminResource;
use App\Models\Jobs\JobListing;
use App\Queries\Jobs\AdminJobs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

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

    public function store(SaveAdminJobRequest $request, CreateAdminJob $create, AdminJobs $catalog): JsonResponse
    {
        $job = $create->handle($request->user(), $request->validated());

        return $this->show($job, $catalog)->response()->setStatusCode(201);
    }

    public function replace(SaveAdminJobRequest $request, JobListing $job, ReplaceAdminJob $replace, AdminJobs $catalog): JobAdminDetailsResource
    {
        $replace->handle($request->user(), $job, $request->validated());

        return $this->show($job, $catalog);
    }

    public function destroy(Request $request, JobListing $job, DeleteAdminJob $delete): Response
    {
        $delete->handle($request->user(), $job);

        return response()->noContent();
    }

    public function update(ModerateJobRequest $request, JobListing $job, ModerateJob $moderate, AdminJobs $jobs): JobAdminDetailsResource
    {
        $moderate->handle($request->user(), $job, JobModerationDecision::from($request->validated('action')), $request->validated('note'));

        return $this->show($job, $jobs);
    }
}
