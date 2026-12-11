<?php

namespace App\Http\Controllers\Jobs\Employer;

use App\Actions\Jobs\CopyJobToDraft;
use App\Actions\Jobs\CreateJobDepartment;
use App\Actions\Jobs\CreateJobDraft;
use App\Actions\Jobs\DeleteJobDraft;
use App\Actions\Jobs\PublishJobForm;
use App\Actions\Jobs\SaveJobFormChanges;
use App\Actions\Jobs\UpdateJobDraft;
use App\Enums\Jobs\JobFormIntent;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Jobs\CreateJobDepartmentRequest;
use App\Http\Requests\Jobs\DeleteJobDraftRequest;
use App\Http\Requests\Jobs\JobFormOptionsRequest;
use App\Http\Requests\Jobs\ListJobDraftsRequest;
use App\Http\Requests\Jobs\PublishJobFormRequest;
use App\Http\Requests\Jobs\StoreJobDraftRequest;
use App\Http\Requests\Jobs\UpdateJobDraftRequest;
use App\Http\Resources\Jobs\JobDepartmentResource;
use App\Http\Resources\Jobs\JobDraftListResource;
use App\Http\Resources\Jobs\JobDraftResource;
use App\Http\Resources\Jobs\JobFormOptionsResource;
use App\Http\Resources\Support\CompactPageCollection;
use App\Http\Resources\Support\EmptyDataResource;
use App\Queries\Jobs\JobFormQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Jobs\JobDrafts;
use Illuminate\Http\JsonResponse;

final readonly class JobFormController
{
    public function __construct(private JobFormQuery $query) {}

    public function options(JobFormOptionsRequest $request, CompanyContext $context): JobFormOptionsResource
    {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::JOBS_MANAGE);
        $selection = $request->safe();

        return new JobFormOptionsResource($this->query->options(
            $company, $request->user(), app()->getLocale(), $request->pageNumber(),
            $selection->nullableInteger('department_id'), $selection->nullableInteger('recruiter_id'),
            $selection->boolean('compact_taxonomy'),
        ));
    }

    public function createDepartment(CreateJobDepartmentRequest $request, CompanyContext $context, CreateJobDepartment $create): JsonResponse
    {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::COMPANY_MANAGE);

        return (new JobDepartmentResource($create->handle($company, $request->validated('name'))))->response()->setStatusCode(201);
    }

    public function index(ListJobDraftsRequest $request, CompanyContext $context): CompactPageCollection
    {
        $rows = $this->query->drafts(
            $this->drafts($request, $context), $request->pageNumber(),
            $request->safe()->boolean('new_only'), $request->validated('search'),
        );

        return new CompactPageCollection($rows, JobDraftListResource::class);
    }

    public function show(CompanyFilterRequest $request, CompanyContext $context, int $draft): JobDraftResource
    {
        $record = $this->drafts($request, $context)->find($draft);

        return $this->resource(JobDrafts::record($record));
    }

    public function hydrate(CompanyFilterRequest $request, CompanyContext $context, int $job): JobDraftResource
    {
        return $this->resource($this->query->editing($this->drafts($request, $context), $job));
    }

    public function store(StoreJobDraftRequest $request, CompanyContext $context, CreateJobDraft $create): JsonResponse
    {
        $result = $create->handle(
            $this->drafts($request, $context), $request->draftForm(), $request->safe()->nullableInteger('job_id'),
            $request->validated('client_key'),
        );

        return $this->resource(JobDrafts::record($result->record), ! $result->created)->response()->setStatusCode($result->created ? 201 : 200);
    }

    public function update(UpdateJobDraftRequest $request, CompanyContext $context, UpdateJobDraft $update, int $draft): JobDraftResource
    {
        $record = $update->handle($this->drafts($request, $context), $draft, $request->safe()->integer('revision'), $request->draftForm());

        return $this->resource(JobDrafts::record($record));
    }

    public function duplicate(CompanyFilterRequest $request, CompanyContext $context, CopyJobToDraft $copy, int $job): JsonResponse
    {
        $record = $copy->handle($this->drafts($request, $context), $job);

        return $this->resource(JobDrafts::record($record))->response()->setStatusCode(201);
    }

    public function publish(
        PublishJobFormRequest $request, CompanyContext $context, PublishJobForm $publish, SaveJobFormChanges $save, int $draft,
    ): JobDraftResource {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::JOBS_MANAGE);
        $revision = $request->safe()->integer('revision');
        $operation = $request->intent() === JobFormIntent::Publish ? $publish : $save;

        return $this->resource($operation->handle($company, $request->user(), $draft, $revision));
    }

    public function destroy(DeleteJobDraftRequest $request, CompanyContext $context, DeleteJobDraft $delete, int $draft): EmptyDataResource
    {
        $delete->handle($this->drafts($request, $context), $draft, $request->safe()->integer('revision'));

        return new EmptyDataResource;
    }

    private function drafts(CompanyFilterRequest $request, CompanyContext $context): JobDrafts
    {
        $actor = $request->user();

        return new JobDrafts($context->require($actor, $request->companyId(), CompanyAccess::JOBS_MANAGE), $actor);
    }

    private function resource(array $draft, ?bool $reused = null): JobDraftResource
    {
        return new JobDraftResource($draft, $this->query->skills($draft['form']), $reused);
    }
}
