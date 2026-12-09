<?php

namespace App\Http\Controllers\Jobs;

use App\Actions\Jobs\ArchiveJob;
use App\Actions\Jobs\CloseJob;
use App\Actions\Jobs\CopyJob;
use App\Actions\Jobs\CreateJob;
use App\Actions\Jobs\DeleteJob;
use App\Actions\Jobs\ExtendJob;
use App\Actions\Jobs\PauseJob;
use App\Actions\Jobs\PublishJob;
use App\Actions\Jobs\RecordJobView;
use App\Actions\Jobs\UpdateJob;
use App\Enums\Jobs\JobCommand;
use App\Http\Controllers\Controller;
use App\Http\Requests\Jobs\EmployerJobsRequest;
use App\Http\Requests\Jobs\JobActionRequest;
use App\Http\Requests\Jobs\JobContextRequest;
use App\Http\Requests\Jobs\JobSearchRequest;
use App\Http\Requests\Jobs\StoreJobRequest;
use App\Http\Requests\Jobs\UpdateJobRequest;
use App\Http\Resources\Jobs\JobEmployerResource;
use App\Http\Resources\Jobs\JobResource;
use App\Models\Jobs\JobListing;
use App\Queries\Jobs\JobQuery;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class JobController extends Controller
{
    public function index(JobSearchRequest $request, JobQuery $query): AnonymousResourceCollection
    {
        $filters = $request->validated();

        return JobResource::collection($query->search($filters, $request->location())->appends($filters));
    }

    public function store(StoreJobRequest $request, CreateJob $create): JsonResponse
    {
        $user = $request->user();
        $companyId = $request->safe()->nullableInteger('company_id');
        $company = CompanyAccess::resolve($user, $companyId);
        abort_if($companyId !== null && $company === null, 403);
        if ($company !== null) {
            Gate::allowIf(CompanyAccess::allows($user, $company, CompanyAccess::JOBS_MANAGE));
        }

        $job = $create->handle($user, $company, $request->jobData());

        return (new JobEmployerResource($job))->response()->setStatusCode(201);
    }

    public function publicShow(string $slug, JobQuery $query, RecordJobView $view): JobResource
    {
        $job = $query->publiclyVisible($slug);
        $view->handle($job);

        return new JobResource($job);
    }

    public function show(Request $request, string $slug, JobQuery $query, RecordJobView $view): JobResource
    {
        $job = $query->visibleTo($slug, $request->user('sanctum'));
        $view->handle($job);

        return new JobResource($job);
    }

    public function employerIndex(EmployerJobsRequest $request, JobQuery $query): AnonymousResourceCollection
    {
        $user = $request->user();
        $company = CompanyAccess::resolve($user, $request->safe()->nullableInteger('company_id'));
        abort_unless($company && CompanyAccess::hasAbility($user, $company, CompanyAccess::JOBS_VIEW), 403, __('jobboard_messages.company_access_forbidden'));

        $filters = $request->validated();

        return JobEmployerResource::collection($query->employerPage($user, $company, $filters)->appends($filters));
    }

    public function employerShow(JobContextRequest $request, int $id, JobQuery $query): JobEmployerResource
    {
        $job = $query->employerJob($id);
        $this->assertCompany($request->safe()->nullableInteger('company_id'), $job);
        Gate::authorize('view', $job);
        $query->attachHistory($job);

        return new JobEmployerResource($job);
    }

    public function update(UpdateJobRequest $request, string $id, JobQuery $query, UpdateJob $update): JsonResponse|JobResource
    {
        $job = $query->forWrite($id);
        $this->assertCompany($request->safe()->nullableInteger('company_id'), $job);
        if (Gate::denies('update', $job)) {
            return response()->json(['message' => __('jobboard_messages.job_edit_forbidden')], 403);
        }

        return new JobEmployerResource($update->handle($job, $request->user(), $request->jobData()));
    }

    public function action(
        JobActionRequest $request,
        int $id,
        JobQuery $query,
        CopyJob $copy,
        PublishJob $publish,
        PauseJob $pause,
        ExtendJob $extend,
        CloseJob $close,
        ArchiveJob $archive,
    ): JsonResponse|JobEmployerResource {
        $job = $query->forWrite($id);
        $this->assertCompany($request->safe()->nullableInteger('company_id'), $job);
        Gate::authorize('update', $job);
        $actor = $request->user();
        $command = $request->command();
        $resource = new JobEmployerResource(match ($command) {
            JobCommand::Copy => $copy->handle($job, $actor),
            JobCommand::Publish => $publish->handle($job, $actor),
            JobCommand::Pause => $pause->handle($job, $actor),
            JobCommand::Extend => $extend->handle($job, $actor, $request->extensionDeadline()),
            JobCommand::Close => $close->handle($job, $actor),
            JobCommand::Archive => $archive->handle($job, $actor),
        });

        return $command === JobCommand::Copy ? $resource->response()->setStatusCode(201) : $resource;
    }

    public function destroy(JobContextRequest $request, string $id, JobQuery $query, DeleteJob $delete): JsonResponse
    {
        $job = $query->forWrite($id);
        $this->assertCompany($request->safe()->nullableInteger('company_id'), $job);
        if (Gate::denies('update', $job)) {
            return response()->json(['message' => __('jobboard_messages.job_delete_forbidden')], 403);
        }
        if (! $delete->handle($job, $request->user())) {
            return response()->json(['message' => __('jobboard_messages.job_archive_required')], 409);
        }

        return response()->json(['message' => __('jobboard_messages.job_deleted')]);
    }

    private function assertCompany(?int $companyId, JobListing $job): void
    {
        abort_if($companyId !== null && $companyId !== (int) $job->company_id, 403);
    }
}
