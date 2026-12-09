<?php

namespace App\Http\Controllers\Recruitment\Employer;

use App\Actions\Recruitment\ManageScorecards;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Recruitment\CompareScorecardsRequest;
use App\Http\Requests\Recruitment\SaveScorecardRequest;
use App\Http\Requests\Recruitment\StoreScorecardTemplateRequest;
use App\Queries\Recruitment\Scorecards;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Http\JsonResponse;

final class ScorecardController
{
    public function templates(CompanyFilterRequest $request, CompanyContext $context, Scorecards $scorecards): JsonResponse
    {
        $scope = $this->scope($request, $context);

        return response()->json(['data' => $scorecards->templates($scope), 'can_manage' => $scope->can(CompanyAccess::STAGES_MANAGE)]);
    }

    public function createTemplate(StoreScorecardTemplateRequest $request, ManageScorecards $scorecards): JsonResponse
    {
        return response()->json(['data' => $scorecards->createTemplate($request->scope(), $request->validated())], 201);
    }

    public function index(CompanyFilterRequest $request, CompanyContext $context, Scorecards $scorecards, int $application): JsonResponse
    {
        return response()->json(['data' => $scorecards->forApplication($this->scope($request, $context), $application)]);
    }

    public function compare(CompareScorecardsRequest $request, Scorecards $scorecards): JsonResponse
    {
        $data = $request->validated();

        ['scores' => $scores, 'template' => $template] = $scorecards->compare($request->scope(), $data['application_ids'], $data['template_id']);

        return response()->json(['data' => $scores, 'template' => $template]);
    }

    public function save(SaveScorecardRequest $request, ManageScorecards $scorecards): JsonResponse
    {
        return response()->json(['data' => $scorecards->save($request->scope(), $request->application(), $request->validated())]);
    }

    private function scope(CompanyFilterRequest $request, CompanyContext $context): RecruitmentScope
    {
        return new RecruitmentScope($context->require($request->user(), $request->companyId(), CompanyAccess::SCORECARDS_WRITE), $request->user());
    }
}
