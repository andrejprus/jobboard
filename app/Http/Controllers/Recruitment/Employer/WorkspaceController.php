<?php

namespace App\Http\Controllers\Recruitment\Employer;

use App\Actions\Recruitment\UpdateJobRecruitment;
use App\Actions\Recruitment\UpdateWorkspaceCompany;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Companies\CompanyProfileRequest;
use App\Http\Requests\Recruitment\UpdateJobRecruitmentRequest;
use App\Http\Requests\Settings\UpdateEmployerSettingsRequest;
use App\Http\Resources\Recruitment\EmployerDashboardResource;
use App\Http\Resources\Recruitment\JobRecruitmentResource;
use App\Http\Resources\Recruitment\WorkspaceCompanyAccessResource;
use App\Http\Resources\Recruitment\WorkspaceCompanyResource;
use App\Http\Resources\Settings\EmployerSettingsResource;
use App\Http\Resources\Support\EmptyDataResource;
use App\Queries\Analytics\EmployerDashboardQuery;
use App\Queries\Recruitment\WorkspaceQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Recruitment\RecruitmentScope;
use App\Services\Settings\AccountSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class WorkspaceController
{
    public function companies(Request $request, WorkspaceQuery $workspace): AnonymousResourceCollection
    {
        ['companies' => $companies, 'default_company_id' => $defaultCompanyId] = $workspace->companies($request->user());

        return WorkspaceCompanyAccessResource::collection($companies)->additional(['default_company_id' => $defaultCompanyId]);
    }

    public function dashboard(CompanyFilterRequest $request, CompanyContext $context, EmployerDashboardQuery $dashboard): EmployerDashboardResource
    {
        $company = $context->selected($request->user(), $request->companyId());

        return new EmployerDashboardResource($company === null ? null : $dashboard->read(new RecruitmentScope($company, $request->user())));
    }

    public function company(CompanyFilterRequest $request, CompanyContext $context, WorkspaceQuery $workspace): WorkspaceCompanyResource|EmptyDataResource
    {
        $company = $context->selected($request->user(), $request->companyId());
        if (! $company) {
            return new EmptyDataResource;
        }

        $editable = CompanyAccess::hasAbility($request->user(), $company, CompanyAccess::COMPANY_MANAGE);

        return new WorkspaceCompanyResource($workspace->companyProfile($company, $editable, $request->user()), $editable);
    }

    public function updateCompany(CompanyProfileRequest $request, UpdateWorkspaceCompany $update, WorkspaceQuery $workspace): WorkspaceCompanyResource
    {
        $scope = $request->scope();
        $company = $update->handle($scope, $request->profileData());

        return new WorkspaceCompanyResource($workspace->companyProfile($company, true, $scope->actor), true);
    }

    public function settings(Request $request, AccountSettings $settings): EmployerSettingsResource
    {
        return new EmployerSettingsResource($settings->read($request->user()));
    }

    public function updateSettings(UpdateEmployerSettingsRequest $request, AccountSettings $settings): EmployerSettingsResource
    {
        return new EmployerSettingsResource($settings->update($request->user(), $request->validated()));
    }

    public function jobDetails(CompanyFilterRequest $request, CompanyContext $context, WorkspaceQuery $workspace, int $job): JobRecruitmentResource
    {
        $scope = new RecruitmentScope($context->require($request->user(), $request->companyId()), $request->user());

        return new JobRecruitmentResource($workspace->jobDetails($scope, $job));
    }

    public function updateJobDetails(UpdateJobRecruitmentRequest $request, UpdateJobRecruitment $update, WorkspaceQuery $workspace, int $job): JobRecruitmentResource
    {
        $scope = $request->scope();
        $update->handle($scope, $job, $request->recruitmentChanges());

        return new JobRecruitmentResource($workspace->jobDetails($scope, $job));
    }
}
