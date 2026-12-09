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
use App\Queries\AtsPipeline\PipelineQuery;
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

    public function show(CompanyFilterRequest $request, CompanyContext $context, PipelineQuery $query, int $application): JsonResponse
    {
        $scope = new RecruitmentScope($context->require($request->user(), $request->companyId()), $request->user());

        return response()->json(['data' => (new ApplicationDetailsResource($query->details($scope, $application), $scope))->resolve($request)]);
    }

    public function pipeline(RecruitmentPipelineRequest $request, PipelineQuery $query): JsonResponse
    {
        $scope = $request->scope();
        $board = $query->board($scope, $request->validated());

        return response()->json((new PipelineResource($board, $scope))->resolve($request));
    }

    public function stages(CompanyFilterRequest $request, CompanyContext $context): JsonResponse
    {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::APPLICATIONS_VIEW);

        return response()->json(['data' => RecruitmentStage::forCompany($company->id)]);
    }

    public function updateStages(UpdatePipelineStagesRequest $request, UpdatePipelineStages $update): JsonResponse
    {
        return response()->json(['data' => $update->handle($request->scope(), $request->validated('stages'))]);
    }

    public function move(MoveApplicationRequest $request, MoveApplicationStage $move, int $application): JsonResponse
    {
        $record = $move->handle($request->scope(), $application, $request->validated('stage_key'), $request->validated('closing_reason'));

        return response()->json(['data' => (new ApplicationEmployerResource($record))->resolve($request)]);
    }

    public function viewed(CompanyFilterRequest $request, CompanyContext $context, MarkApplicationViewed $markViewed, int $application): JsonResponse
    {
        $markViewed->handle(new RecruitmentScope($context->require($request->user(), $request->companyId()), $request->user()), $application);

        return response()->json(['data' => null]);
    }

    public function assign(AssignApplicationRequest $request, AssignApplication $assign, int $application): JsonResponse
    {
        $assignedTo = $request->validated('assigned_to');
        $record = $assign->handle($request->scope(), $application, $assignedTo === null ? null : (int) $assignedTo);

        return response()->json(['data' => (new ApplicationEmployerResource($record))->resolve($request)]);
    }

    public function note(StoreApplicationNoteRequest $request, AddApplicationNote $add, int $application): JsonResponse
    {
        $id = $add->handle($request->scope(), $application, $request->validated('body'));

        return response()->json(['data' => ['id' => $id]], 201);
    }
}
