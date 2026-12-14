<?php

namespace App\Http\Controllers\Jobs;

use App\Actions\Jobs\ApplyBulkJobCommand;
use App\Actions\Jobs\ApplyJobCommand;
use App\Actions\Jobs\CreateJob;
use App\Actions\Jobs\DeleteJob;
use App\Actions\Jobs\RecordJobView;
use App\Actions\Jobs\UpdateJob;
use App\Enums\Jobs\JobCommand;
use App\Exceptions\ApiProblem;
use App\Http\Controllers\Controller;
use App\Http\Requests\Jobs\BulkJobActionRequest;
use App\Http\Requests\Jobs\EmployerJobsRequest;
use App\Http\Requests\Jobs\JobActionRequest;
use App\Http\Requests\Jobs\JobContextRequest;
use App\Http\Requests\Jobs\JobSearchRequest;
use App\Http\Requests\Jobs\StoreJobRequest;
use App\Http\Requests\Jobs\UpdateJobRequest;
use App\Http\Resources\Jobs\BulkJobActionResource;
use App\Http\Resources\Jobs\HomeJobResource;
use App\Http\Resources\Jobs\JobEmployerResource;
use App\Http\Resources\Jobs\JobListResource;
use App\Http\Resources\Jobs\JobManagementResource;
use App\Http\Resources\Jobs\JobPublicResource;
use App\Http\Resources\Jobs\PartnerVacancyResource;
use App\Http\Resources\Jobs\UztVacancyResource;
use App\Http\Resources\Support\MessageResource;
use App\Models\Jobs\JobListing;
use App\Queries\Jobs\ExternalVacancyConditions;
use App\Queries\Jobs\JobFilterLabels;
use App\Queries\Jobs\JobManagementQuery;
use App\Queries\Jobs\JobQuery;
use App\Queries\Jobs\PartnerSearch;
use App\Queries\Jobs\UztSearch;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class JobController extends Controller
{
    public function index(
        JobSearchRequest $request,
        JobQuery $query,
        JobFilterLabels $labels,
        PartnerSearch $partners,
        UztSearch $uzt,
        ExternalVacancyConditions $conditions,
    ): AnonymousResourceCollection {
        $filters = $request->validated();
        $page = (int) ($filters['page'] ?? 1);

        return JobListResource::collection($query->search($filters, $request->location())->appends($filters))
            ->additional($labels->forResults($filters, $request->location())
                + PartnerVacancyResource::section($partners->page($filters, $page, conditions: $conditions))
                + UztVacancyResource::section($uzt->page($filters, $page, conditions: $conditions)));
    }

    public function store(StoreJobRequest $request, CreateJob $create): JsonResponse
    {
        $user = $request->user();
        $companyId = $request->safe()->nullableInteger('company_id');
        $company = $companyId === null ? null : CompanyAccess::resolve($user, $companyId);
        abort_if($companyId !== null && $company === null, 403);
        if ($company !== null) {
            Gate::allowIf(CompanyAccess::allows($user, $company, CompanyAccess::JOBS_MANAGE));
        }

        $job = $create->handle($user, $company, $request->jobData());

        return (new JobEmployerResource($job))->response()->setStatusCode(201);
    }

    public function publicShow(string $slug, JobQuery $query, RecordJobView $view): JobPublicResource
    {
        $job = $query->publiclyVisible($slug);
        $view->handle($job);

        return new JobPublicResource($job, includeUnverifiedCompany: true);
    }

    public function similar(string $slug, JobQuery $query): AnonymousResourceCollection
    {
        return HomeJobResource::collection($query->similarTo($slug));
    }

    public function show(Request $request, string $slug, JobQuery $query, RecordJobView $view): JobPublicResource
    {
        $job = $query->visibleTo($slug, $request->user('sanctum'));
        $view->handle($job);

        return new JobPublicResource($job);
    }

    public function employerIndex(EmployerJobsRequest $request, JobQuery $query, JobManagementQuery $management): AnonymousResourceCollection
    {
        $user = $request->user();
        $company = CompanyAccess::resolve($user, $request->safe()->nullableInteger('company_id'));
        ApiProblem::unless($company && CompanyAccess::hasAbility($user, $company, CompanyAccess::JOBS_VIEW), 403, 'jobboard_messages.company_access_forbidden');

        $filters = $request->validated();
        if (($filters['view'] ?? null) === 'management') {
            return JobManagementResource::collection($management->page($user, $company, $filters)->appends($filters));
        }

        return JobEmployerResource::collection($query->employerPage($user, $company, $filters)->appends($filters));
    }

    public function employerShow(JobContextRequest $request, int $id, JobQuery $query, JobManagementQuery $management): JobEmployerResource
    {
        $job = $query->employerJob($id);
        $this->assertCompany($request->safe()->nullableInteger('company_id'), $job);
        Gate::authorize('view', $job);
        if (CompanyAccess::allows($request->user(), $job->company, CompanyAccess::APPLICATIONS_VIEW, $job->id)) {
            $job->loadCount('applications');
        }
        $query->attachHistory($job);
        $job->setAttribute('management_actions', $management->actionsFor($request->user(), $job));

        return new JobEmployerResource($job);
    }

    public function update(UpdateJobRequest $request, string $id, JobQuery $query, UpdateJob $update): JsonResponse|JobEmployerResource
    {
        $job = $query->forWrite($id);
        $this->assertCompany($request->safe()->nullableInteger('company_id'), $job);
        if (Gate::denies('update', $job)) {
            return (new MessageResource(__('jobboard_messages.job_edit_forbidden')))->response()->setStatusCode(403);
        }

        return new JobEmployerResource($update->handle($job, $request->user(), $request->jobData()));
    }

    public function action(JobActionRequest $request, int $id, JobQuery $query, ApplyJobCommand $update): JsonResponse|JobEmployerResource
    {
        $job = $query->forWrite($id);
        $this->assertCompany($request->safe()->nullableInteger('company_id'), $job);
        Gate::authorize('update', $job);
        $command = $request->command();
        $deadline = $command === JobCommand::Extend ? $request->extensionDeadline() : null;
        $updated = $update->handle($job, $request->user(), $command, $deadline)->loadMissing(JobQuery::employerRelations());
        $resource = new JobEmployerResource($updated);

        return $command === JobCommand::Copy ? $resource->response()->setStatusCode(201) : $resource;
    }

    public function bulkAction(BulkJobActionRequest $request, ApplyBulkJobCommand $update): BulkJobActionResource
    {
        $scope = $request->scope();
        $number = $update->handle($scope->company, $scope->actor, $request->jobIds(), $request->command(), $request->deadline());

        return new BulkJobActionResource($number);
    }

    public function destroy(JobContextRequest $request, string $id, JobQuery $query, DeleteJob $delete): JsonResponse
    {
        $job = $query->forWrite($id);
        $this->assertCompany($request->safe()->nullableInteger('company_id'), $job);
        if (Gate::denies('update', $job)) {
            return (new MessageResource(__('jobboard_messages.job_delete_forbidden')))->response()->setStatusCode(403);
        }
        if (! $delete->handle($job, $request->user())) {
            return (new MessageResource(__('jobboard_messages.job_archive_required')))->response()->setStatusCode(409);
        }

        return (new MessageResource(__('jobboard_messages.job_deleted')))->response();
    }

    private function assertCompany(?int $companyId, JobListing $job): void
    {
        abort_if($companyId !== null && $companyId !== (int) $job->company_id, 403);
    }
}
