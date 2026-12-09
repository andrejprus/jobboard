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
use App\Http\Requests\Companies\CompanyPageRequest;
use App\Http\Requests\Jobs\CreateJobDepartmentRequest;
use App\Http\Requests\Jobs\DeleteJobDraftRequest;
use App\Http\Requests\Jobs\PublishJobFormRequest;
use App\Http\Requests\Jobs\StoreJobDraftRequest;
use App\Http\Requests\Jobs\UpdateJobDraftRequest;
use App\Http\Resources\Jobs\JobDraftListResource;
use App\Queries\Jobs\JobFormQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Jobs\JobDrafts;
use Illuminate\Http\JsonResponse;

final readonly class JobFormController
{
    public function __construct(private JobFormQuery $query) {}

    public function options(CompanyFilterRequest $request, CompanyContext $context): JsonResponse
    {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::JOBS_MANAGE);

        return response()->json(['data' => $this->query->options($company, $request->user(), app()->getLocale())]);
    }

    public function createDepartment(CreateJobDepartmentRequest $request, CompanyContext $context, CreateJobDepartment $create): JsonResponse
    {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::COMPANY_MANAGE);

        return response()->json(['data' => $create->handle($company, $request->validated('name'))], 201);
    }

    public function index(CompanyPageRequest $request, CompanyContext $context): JsonResponse
    {
        $rows = $this->query->drafts($this->drafts($request, $context), $request->pageNumber());

        return response()->json([
            'data' => JobDraftListResource::collection($rows->getCollection())->resolve($request),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
        ]);
    }

    public function show(CompanyFilterRequest $request, CompanyContext $context, int $draft): JsonResponse
    {
        $record = $this->drafts($request, $context)->find($draft);

        return $this->response(JobDrafts::record($record));
    }

    public function hydrate(CompanyFilterRequest $request, CompanyContext $context, int $job): JsonResponse
    {
        return $this->response($this->query->editing($this->drafts($request, $context), $job));
    }

    public function store(StoreJobDraftRequest $request, CompanyContext $context, CreateJobDraft $create): JsonResponse
    {
        $result = $create->handle(
            $this->drafts($request, $context), $request->draftForm(), $request->safe()->nullableInteger('job_id'),
            $request->validated('client_key'),
        );

        return $this->response(JobDrafts::record($result->record), $result->created ? 201 : 200, ['reused' => ! $result->created]);
    }

    public function update(UpdateJobDraftRequest $request, CompanyContext $context, UpdateJobDraft $update, int $draft): JsonResponse
    {
        $record = $update->handle($this->drafts($request, $context), $draft, $request->safe()->integer('revision'), $request->draftForm());

        return $this->response(JobDrafts::record($record));
    }

    public function duplicate(CompanyFilterRequest $request, CompanyContext $context, CopyJobToDraft $copy, int $job): JsonResponse
    {
        $record = $copy->handle($this->drafts($request, $context), $job);

        return $this->response(JobDrafts::record($record), 201);
    }

    public function publish(
        PublishJobFormRequest $request, CompanyContext $context, PublishJobForm $publish, SaveJobFormChanges $save, int $draft,
    ): JsonResponse {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::JOBS_MANAGE);
        $revision = $request->safe()->integer('revision');
        $operation = $request->intent() === JobFormIntent::Publish ? $publish : $save;

        return $this->response($operation->handle($company, $request->user(), $draft, $revision));
    }

    public function destroy(DeleteJobDraftRequest $request, CompanyContext $context, DeleteJobDraft $delete, int $draft): JsonResponse
    {
        $delete->handle($this->drafts($request, $context), $draft, $request->safe()->integer('revision'));

        return response()->json(['data' => null]);
    }

    private function drafts(CompanyFilterRequest $request, CompanyContext $context): JobDrafts
    {
        $actor = $request->user();

        return new JobDrafts($context->require($actor, $request->companyId(), CompanyAccess::JOBS_MANAGE), $actor);
    }

    private function response(array $data, int $status = 200, array $metadata = []): JsonResponse
    {
        return response()->json(['data' => [...$data, 'skills' => $this->query->skills($data['form']), ...$metadata]], $status);
    }
}
