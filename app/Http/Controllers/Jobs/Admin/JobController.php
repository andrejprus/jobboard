<?php

namespace App\Http\Controllers\Jobs\Admin;

use App\Actions\Jobs\CreateAdminJob;
use App\Actions\Jobs\DeleteAdminJob;
use App\Actions\Jobs\ModerateJob;
use App\Actions\Jobs\ReplaceAdminJob;
use App\Enums\Jobs\JobModerationDecision;
use App\Http\Requests\Jobs\JobFormOptionsRequest;
use App\Http\Requests\Jobs\SaveAdminJobRequest;
use App\Http\Requests\Jobs\SearchAdminJobsRequest;
use App\Http\Requests\Moderation\ModerateJobRequest;
use App\Http\Resources\Jobs\Admin\JobAdminDetailsResource;
use App\Http\Resources\Jobs\Admin\JobAdminResource;
use App\Http\Resources\Jobs\JobFormOptionsResource;
use App\Models\Jobs\JobListing;
use App\Queries\Jobs\AdminJobs;
use App\Queries\Jobs\JobFormQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class JobController
{
    public function index(SearchAdminJobsRequest $request, AdminJobs $jobs): AnonymousResourceCollection
    {
        $filters = $request->validated();

        [$page, $counts] = $jobs->pageWithCounts($filters, $request->pageSize());

        return JobAdminResource::collection($page->appends($filters))->additional(['meta' => ['status_counts' => $counts]]);
    }

    public function options(JobFormOptionsRequest $request, JobFormQuery $query): JobFormOptionsResource
    {
        $selection = $request->safe();

        return new JobFormOptionsResource($query->adminOptions(
            $selection->integer('company_id'), $request->user(), app()->getLocale(),
            $request->pageNumber(), $selection->nullableInteger('department_id'), $selection->nullableInteger('recruiter_id'),
            $selection->nullableInteger('company_office_id'),
        ));
    }

    public function show(Request $request, JobListing $job, AdminJobs $jobs): JobAdminDetailsResource
    {
        return new JobAdminDetailsResource($jobs->details($job, $request->user()->can('admin.users.roles')));
    }

    public function store(SaveAdminJobRequest $request, CreateAdminJob $create, AdminJobs $catalog): JsonResponse
    {
        $job = $create->handle($request->user(), $request->validated());

        return $this->show($request, $job, $catalog)->response()->setStatusCode(201);
    }

    public function replace(SaveAdminJobRequest $request, JobListing $job, ReplaceAdminJob $replace, AdminJobs $catalog): JobAdminDetailsResource
    {
        $replace->handle($request->user(), $job, $request->validated());

        return $this->show($request, $job, $catalog);
    }

    public function destroy(Request $request, JobListing $job, DeleteAdminJob $delete): Response
    {
        $delete->handle($request->user(), $job);

        return response()->noContent();
    }

    public function update(ModerateJobRequest $request, JobListing $job, ModerateJob $moderate, AdminJobs $jobs): JobAdminDetailsResource
    {
        $moderate->handle($request->user(), $job, JobModerationDecision::from($request->validated('action')), $request->validated('note'));

        return $this->show($request, $job, $jobs);
    }
}
