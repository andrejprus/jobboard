<?php

namespace App\Http\Controllers\Recruitment\Employer;

use App\Actions\Recruitment\UpdateJobRecruitment;
use App\Actions\Recruitment\UpdateWorkspaceCompany;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Companies\CompanyProfileRequest;
use App\Http\Requests\Recruitment\UpdateJobRecruitmentRequest;
use App\Http\Requests\Settings\UpdateEmployerSettingsRequest;
use App\Http\Resources\Applications\Employer\ApplicationEmployerResource;
use App\Http\Resources\Recruitment\WorkspaceCompanyResource;
use App\Queries\Analytics\RecruitmentMetrics;
use App\Queries\Applications\ApplicationQuery;
use App\Queries\Recruitment\WorkspaceQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Recruitment\RecruitmentScope;
use App\Services\Settings\AccountSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkspaceController
{
    public function companies(Request $request, WorkspaceQuery $workspace): JsonResponse
    {
        ['companies' => $companies, 'default_company_id' => $defaultCompanyId] = $workspace->companies($request->user());

        return response()->json(['data' => $companies, 'default_company_id' => $defaultCompanyId]);
    }

    public function dashboard(CompanyFilterRequest $request, CompanyContext $context, ApplicationQuery $applications): JsonResponse
    {
        $company = $context->selected($request->user(), $request->companyId());
        if (! $company) {
            return response()->json(['data' => ['company' => null]]);
        }

        $user = $request->user();
        $scope = new RecruitmentScope($company, $user);
        $canView = $scope->can(CompanyAccess::APPLICATIONS_VIEW);

        return response()->json(['data' => [
            'company' => [...$company->only(['id', 'name']), 'verified' => $company->verified_at !== null],
            'role' => CompanyAccess::role($user, $company),
            'metrics' => $canView ? (new RecruitmentMetrics($scope, []))->summary(CompanyAccess::APPLICATIONS_VIEW) : null,
            'latest_applications' => $canView ? ApplicationEmployerResource::collection($applications->recent($scope, 5))->resolve($request) : [],
            'can_manage_jobs' => CompanyAccess::allows($user, $company, CompanyAccess::JOBS_MANAGE),
        ]]);
    }

    public function company(CompanyFilterRequest $request, CompanyContext $context, WorkspaceQuery $workspace): JsonResponse
    {
        $company = $context->selected($request->user(), $request->companyId());
        if (! $company) {
            return response()->json(['data' => null]);
        }

        $editable = CompanyAccess::hasAbility($request->user(), $company, CompanyAccess::COMPANY_MANAGE);
        $resource = new WorkspaceCompanyResource($workspace->companyProfile($company), $editable);

        return response()->json(['data' => $resource->resolve($request)]);
    }

    public function updateCompany(CompanyProfileRequest $request, UpdateWorkspaceCompany $update, WorkspaceQuery $workspace): JsonResponse
    {
        $scope = $request->scope();
        $company = $update->handle($scope, $request->profileData());
        $resource = new WorkspaceCompanyResource($workspace->companyProfile($company), $scope->can(CompanyAccess::COMPANY_MANAGE));

        return response()->json(['data' => $resource->resolve($request)]);
    }

    public function settings(Request $request, AccountSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->read($request->user())]);
    }

    public function updateSettings(UpdateEmployerSettingsRequest $request, AccountSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->update($request->user(), $request->validated())]);
    }

    public function jobDetails(CompanyFilterRequest $request, CompanyContext $context, WorkspaceQuery $workspace, int $job): JsonResponse
    {
        $scope = new RecruitmentScope($context->require($request->user(), $request->companyId()), $request->user());

        return response()->json(['data' => $workspace->jobDetails($scope, $job)]);
    }

    public function updateJobDetails(UpdateJobRecruitmentRequest $request, UpdateJobRecruitment $update, WorkspaceQuery $workspace, int $job): JsonResponse
    {
        $scope = $request->scope();
        $update->handle($scope, $job, $request->validated());

        return response()->json(['data' => $workspace->jobDetails($scope, $job)]);
    }
}
