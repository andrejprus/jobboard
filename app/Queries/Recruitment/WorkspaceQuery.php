<?php

namespace App\Queries\Recruitment;

use App\Enums\Applications\ApplicationStatus;
use App\Enums\Jobs\JobPriority;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Jobs\RecruitmentJobDetail;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder;

final class WorkspaceQuery
{
    public function companies(User $user): array
    {
        $records = CompanyAccess::companies($user)->orderBy('name')->orderBy('id')->get(['id', 'name', 'user_id']);
        $members = CompanyAccess::activeMemberships($user)->whereIn('company_id', $records->modelKeys())
            ->get(['company_id', 'role', 'permissions'])->keyBy('company_id');
        $companies = $records->map(fn (Company $company) => [
            ...$company->only(['id', 'name']),
            ...CompanyAccess::summary($user, $company, $members->get($company->id)),
        ]);

        return ['companies' => $companies, 'default_company_id' => CompanyAccess::defaultCompanyId($user)];
    }

    public function companyProfile(Company $company): array
    {
        return [
            'company' => $company,
            'profile' => CompanyProfile::find($company->id),
            'review' => $company->adminReview()->first(['status', 'publishing_restricted', 'note']),
        ];
    }

    public function jobDetails(RecruitmentScope $scope, int $job): array
    {
        $jobRecord = $scope->jobs()->findOrFail($job);
        $details = RecruitmentJobDetail::query()->where('company_id', $scope->company->id)->whereBelongsTo($jobRecord, 'job')->first();
        $canViewApplications = $scope->can(CompanyAccess::APPLICATIONS_VIEW);
        $hires = $canViewApplications
            ? $scope->applications()->whereBelongsTo($jobRecord, 'job')->whereNull('withdrawn_at')
                ->where(static fn (Builder $applications) => $applications->whereRelation('recruitmentCase', 'public_status', ApplicationStatus::Hired)
                    ->orWhere(static fn (Builder $legacy) => $legacy->doesntHave('recruitmentCase')->where('status', ApplicationStatus::Hired)))
                ->count()
            : null;
        $applications = Application::query()->whereBelongsTo($jobRecord, 'job')->select('id');
        $canViewOffers = $scope->can(CompanyAccess::OFFERS_VIEW);

        return [
            'assigned_to' => $details->assigned_to ?? null,
            'priority' => $details?->getRawOriginal('priority') ?? JobPriority::Normal->value,
            'openings' => $details->openings ?? 1,
            'hired' => $hires,
            'remaining' => $hires === null ? null : max(($details->openings ?? 1) - $hires, 0),
            'saves' => $jobRecord->favorites()->count(),
            'interviews' => ! $canViewApplications ? null : RecruitmentInterview::query()->forHiringMetrics()
                ->where('company_id', $scope->company->id)->whereIn('application_id', $applications)->count(),
            'offers' => ! $canViewOffers ? null : RecruitmentStageTransition::query()->where('company_id', $scope->company->id)
                ->whereIn('application_id', $applications)->where('public_status', ApplicationStatus::Offer)->distinct()->count('application_id'),
            'can_manage' => $jobRecord->archived_at === null && CompanyAccess::allows($scope->actor, $scope->company, CompanyAccess::JOBS_MANAGE, $jobRecord->id),
        ];
    }
}
