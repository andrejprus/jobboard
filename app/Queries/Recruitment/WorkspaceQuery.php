<?php

namespace App\Queries\Recruitment;

use App\Enums\Applications\ApplicationStatus;
use App\Enums\Jobs\JobPriority;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentStageDefinition;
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

    public function companyProfile(Company $company, bool $editable = false, ?User $actor = null): array
    {
        if ($editable) {
            $company->load([
                'offices' => fn ($relation) => $relation->with('country:id,code')->orderByDesc('is_headquarters')->orderBy('id')->limit(50),
                'contacts' => fn ($relation) => $relation->orderBy('id')->limit(30),
                'socialLinks' => fn ($relation) => $relation->orderBy('sort_order')->orderBy('id')->limit(30),
                'departments' => fn ($relation) => $relation->orderBy('sort_order')->orderBy('id')->limit(80),
                'catalogSelections' => fn ($relation) => $relation->orderBy('kind')->orderBy('id')->limit(200),
                'hiringStages' => fn ($relation) => $relation->orderBy('sort_order')->orderBy('id')->limit(40),
                'certifications' => fn ($relation) => $relation->orderBy('id')->limit(30),
                'profileActivity' => fn ($relation) => $relation->limit(12),
            ]);
        }

        return [
            'company' => $company,
            'profile' => CompanyProfile::find($company->id),
            'review' => $company->adminReview()->first(['status', 'publishing_restricted', 'note']),
            'ownTeamProfile' => $actor === null ? null : $company->members()->where('user_id', $actor->id)->enabled()->first(),
            'managementOptions' => $editable && $actor !== null ? $this->managementOptions($company, $actor) : [],
        ];
    }

    private function managementOptions(Company $company, User $actor): array
    {
        return [
            'parent_company_options' => CompanyAccess::companies($actor)->whereKeyNot($company->id)->orderBy('name')
                ->limit(50)->get(['id', 'name'])->map(fn ($row) => ['value' => $row->id, 'label' => $row->name]),
            'member_options' => $company->members()->where('active', true)->with('user:id,name')->orderBy('id')
                ->limit(100)->get(['id', 'user_id'])->filter(fn ($row) => $row->user !== null)
                ->map(fn ($row) => ['value' => $row->id, 'label' => (string) $row->user?->getAttribute('name')])->values(),
            'pipeline_options' => RecruitmentStageDefinition::query()->whereBelongsTo($company)->orderBy('position')
                ->limit(30)->get(['id', 'name'])->map(fn ($row) => ['value' => $row->id, 'label' => $row->name]),
            'document_options' => $company->documents()->whereIn('type', ['certificate', 'verification_document'])->orderBy('title')
                ->limit(50)->get(['id', 'title'])->map(fn ($row) => ['value' => $row->id, 'label' => $row->title]),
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
