<?php

namespace App\Queries\Recruitment;

use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;

final class WorkspaceQuery
{
    public function companies(User $user): array
    {
        $companies = CompanyAccess::companies($user)->orderBy('name')->orderBy('id')->get()->map(fn (Company $company) => [
            ...$company->only(['id', 'name']),
            'role' => CompanyAccess::role($user, $company),
            'abilities' => array_values(array_filter(CompanyAccess::ABILITIES, fn (string $ability) => CompanyAccess::hasAbility($user, $company, $ability))),
            'can_create_jobs' => CompanyAccess::allows($user, $company, CompanyAccess::JOBS_MANAGE),
        ]);

        return ['companies' => $companies, 'default_company_id' => CompanyAccess::resolve($user)?->id];
    }

    public function companyProfile(Company $company): array
    {
        return [
            'company' => $company,
            'profile' => CompanyProfile::find($company->id),
            'review' => DB::table('company_admin_reviews')->where('company_id', $company->id)->first(['status', 'publishing_restricted', 'note']),
        ];
    }

    public function jobDetails(RecruitmentScope $scope, int $job): array
    {
        $jobRecord = $scope->jobs()->findOrFail($job);
        $details = DB::table('recruitment_job_details')->where('company_id', $scope->company->id)->where('job_id', $job)->first();
        $canViewApplications = $scope->can(CompanyAccess::APPLICATIONS_VIEW);
        $hires = $canViewApplications
            ? $scope->applicationsWithCases()->where('applications.job_id', $job)->whereNull('applications.withdrawn_at')
                ->whereRaw("COALESCE(cases.public_status, applications.status) = 'hired'")->count()
            : null;
        $applications = $canViewApplications
            ? $scope->applications()->where('job_id', $job)->select('id')
            : null;

        return [
            'assigned_to' => $details->assigned_to ?? null,
            'priority' => $details->priority ?? 'normal',
            'openings' => $details->openings ?? 1,
            'hired' => $hires,
            'remaining' => $hires === null ? null : max(($details->openings ?? 1) - $hires, 0),
            'saves' => DB::table('candidate_favorites')->where('job_id', $job)->count(),
            'interviews' => $applications === null ? null : DB::table('recruitment_interviews')->whereIn('application_id', $applications)->whereNotIn('status', ['cancelled', 'declined'])->count(),
            'offers' => $applications === null ? null : DB::table('recruitment_stage_transitions')->whereIn('application_id', $applications)->where('public_status', 'offer')->distinct()->count('application_id'),
            'can_manage' => CompanyAccess::allows($scope->actor, $scope->company, CompanyAccess::JOBS_MANAGE, $jobRecord->id),
        ];
    }
}
