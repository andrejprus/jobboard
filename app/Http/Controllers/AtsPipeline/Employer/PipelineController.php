<?php

namespace App\Http\Controllers\AtsPipeline\Employer;

use App\Actions\Applications\AddApplicationNote;
use App\Actions\AtsPipeline\AssignApplication;
use App\Actions\AtsPipeline\MarkApplicationViewed;
use App\Actions\AtsPipeline\UpdatePipelineStages;
use App\Actions\JobOffers\MoveApplicationStage;
use App\Http\Requests\Applications\StoreApplicationNoteRequest;
use App\Http\Requests\AtsPipeline\AssignApplicationRequest;
use App\Http\Requests\AtsPipeline\MoveApplicationRequest;
use App\Http\Requests\AtsPipeline\RecruitmentApplicationIndexRequest;
use App\Http\Requests\AtsPipeline\RecruitmentPipelineRequest;
use App\Http\Requests\AtsPipeline\UpdatePipelineStagesRequest;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Resources\Applications\Employer\ApplicationEmployerResource;
use App\Http\Resources\AtsPipeline\ApplicationDetailsResource;
use App\Http\Resources\AtsPipeline\PipelineResource;
use App\Http\Resources\AtsPipeline\PipelineStageResource;
use App\Http\Resources\Support\EmptyDataResource;
use App\Http\Resources\Support\IdentifierResource;
use App\Queries\AtsPipeline\PipelineQuery;
use App\Queries\JobOffers\PipelineAvailability;
use App\Services\AtsPipeline\RecruitmentStage;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class PipelineController
{
    public function applications(RecruitmentApplicationIndexRequest $request, PipelineQuery $query): AnonymousResourceCollection
    {
        return ApplicationEmployerResource::collection(
            $query->applications($request->scope(), $request->validated())->withQueryString(),
        );
    }

    public function show(CompanyFilterRequest $request, CompanyContext $context, PipelineAvailability $query, int $application): ApplicationDetailsResource
    {
        $scope = new RecruitmentScope($context->require($request->user(), $request->companyId()), $request->user());

        return new ApplicationDetailsResource($query->details($scope, $application));
    }

    public function pipeline(RecruitmentPipelineRequest $request, PipelineAvailability $query): PipelineResource
    {
        return new PipelineResource($query->board($request->scope(), $request->validated()));
    }

    public function stages(CompanyFilterRequest $request, CompanyContext $context): AnonymousResourceCollection
    {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::APPLICATIONS_VIEW);

        return PipelineStageResource::collection(RecruitmentStage::forCompany($company->id));
    }

    public function updateStages(UpdatePipelineStagesRequest $request, UpdatePipelineStages $update): AnonymousResourceCollection
    {
        return PipelineStageResource::collection($update->handle($request->scope(), $request->stages()));
    }

    public function move(MoveApplicationRequest $request, MoveApplicationStage $move, int $application): ApplicationEmployerResource
    {
        $record = $move->handle(
            $request->scope(), $application, $request->validated('stage_key'),
            $request->validated('closing_reason'), $request->validated('closing_reason_code'),
        );

        return new ApplicationEmployerResource($record);
    }

    public function viewed(CompanyFilterRequest $request, CompanyContext $context, MarkApplicationViewed $markViewed, int $application): EmptyDataResource
    {
        $markViewed->handle(new RecruitmentScope($context->require($request->user(), $request->companyId()), $request->user()), $application);

        return new EmptyDataResource;
    }

    public function assign(AssignApplicationRequest $request, AssignApplication $assign, int $application): ApplicationEmployerResource
    {
        $assignedTo = $request->validated('assigned_to');
        $record = $assign->handle($request->scope(), $application, $assignedTo === null ? null : (int) $assignedTo);

        return new ApplicationEmployerResource($record);
    }

    public function note(StoreApplicationNoteRequest $request, AddApplicationNote $add, int $application): JsonResponse
    {
        $id = $add->handle($request->scope(), $application, $request->validated());

        return (new IdentifierResource($id))->response()->setStatusCode(201);
    }
}
