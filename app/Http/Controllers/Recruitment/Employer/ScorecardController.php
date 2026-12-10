<?php

namespace App\Http\Controllers\Recruitment\Employer;

use App\Actions\Recruitment\ManageScorecards;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Recruitment\CompareScorecardsRequest;
use App\Http\Requests\Recruitment\SaveScorecardRequest;
use App\Http\Requests\Recruitment\StoreScorecardTemplateRequest;
use App\Http\Resources\Recruitment\ScorecardComparisonResource;
use App\Http\Resources\Recruitment\ScorecardResource;
use App\Http\Resources\Recruitment\ScorecardTemplateResource;
use App\Queries\Recruitment\Scorecards;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ScorecardController
{
    public function templates(CompanyFilterRequest $request, CompanyContext $context, Scorecards $scorecards): AnonymousResourceCollection
    {
        $scope = $this->scope($request, $context);

        return ScorecardTemplateResource::collection($scorecards->templates($scope))
            ->additional(['can_manage' => $scope->can(CompanyAccess::STAGES_MANAGE)]);
    }

    public function createTemplate(StoreScorecardTemplateRequest $request, ManageScorecards $scorecards): JsonResponse
    {
        $template = $scorecards->createTemplate($request->scope(), $request->validated());

        return (new ScorecardTemplateResource($template))->response()->setStatusCode(201);
    }

    public function index(CompanyFilterRequest $request, CompanyContext $context, Scorecards $scorecards, int $application): AnonymousResourceCollection
    {
        return ScorecardResource::collection($scorecards->forApplication($this->scope($request, $context), $application));
    }

    public function compare(CompareScorecardsRequest $request, Scorecards $scorecards): ScorecardComparisonResource
    {
        $data = $request->validated();

        return new ScorecardComparisonResource($scorecards->compare($request->scope(), $data['application_ids'], $data['template_id']));
    }

    public function save(SaveScorecardRequest $request, ManageScorecards $scorecards): AnonymousResourceCollection
    {
        return ScorecardResource::collection($scorecards->save($request->scope(), $request->application(), $request->validated()));
    }

    private function scope(CompanyFilterRequest $request, CompanyContext $context): RecruitmentScope
    {
        return new RecruitmentScope($context->require($request->user(), $request->companyId(), CompanyAccess::SCORECARDS_WRITE), $request->user());
    }
}
