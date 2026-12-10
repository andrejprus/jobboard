<?php

namespace App\Queries\Interviews;

use App\Enums\Interviews\InterviewStatus;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final class InterviewQuery
{
    public const RELATIONS = ['application.job.company:id,name', 'application.job:id,company_id,title'];

    /** @return LengthAwarePaginator<int, RecruitmentInterview> */
    public function employerPage(RecruitmentScope $scope, array $filters): LengthAwarePaginator
    {
        return $this->companyInterviews($scope, CompanyAccess::APPLICATIONS_VIEW)
            ->when(! empty($filters['organizer_id']), fn ($query) => $query->where('organizer_id', $filters['organizer_id']))
            ->when(! empty($filters['from']), fn ($query) => $query->whereDate('starts_at', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($query) => $query->whereDate('starts_at', '<=', $filters['to']))
            ->orderByRaw('CASE WHEN starts_at >= ? THEN 0 ELSE 1 END', [now()])
            ->orderBy('starts_at')->paginate(30, page: (int) ($filters['page'] ?? 1));
    }

    /** @return LengthAwarePaginator<int, RecruitmentInterview> */
    public function candidatePage(User $candidate, array $filters): LengthAwarePaginator
    {
        return $this->candidateInterviews($candidate)
            ->when(isset($filters['application_id']), fn (Builder $query) => $query->where('application_id', $filters['application_id']))
            ->when(isset($filters['interview_id']), fn (Builder $query) => $query->whereKey($filters['interview_id']))
            ->latest('starts_at')->paginate(30, page: (int) ($filters['page'] ?? 1));
    }

    /** @return Collection<int, RecruitmentInterview> */
    public function candidateApplicationPreview(User $candidate, int $application, int $company): Collection
    {
        $now = now();

        return $this->candidateInterviews($candidate)->without(self::RELATIONS)
            ->where('application_id', $application)->where('company_id', $company)
            ->orderByRaw('CASE WHEN starts_at >= ? THEN 0 ELSE 1 END', [$now])
            ->orderByRaw('CASE WHEN starts_at >= ? THEN starts_at END', [$now])
            ->orderByDesc('starts_at')->orderByDesc('id')->limit(3)->get(['id', 'status', 'starts_at']);
    }

    public function companyInterviews(RecruitmentScope $scope, string $ability): Builder
    {
        return RecruitmentInterview::query()->where('company_id', $scope->company->id)
            ->whereIn('application_id', $scope->applications($ability)->select('applications.id'))
            ->with(self::RELATIONS);
    }

    public function upcomingCount(RecruitmentScope $scope): int
    {
        return $this->companyInterviews($scope, CompanyAccess::APPLICATIONS_VIEW)
            ->whereIn('status', [InterviewStatus::Invited->value, InterviewStatus::Accepted->value, InterviewStatus::RescheduleRequested->value])
            ->where('starts_at', '>=', now())->count();
    }

    public function candidateInterviews(User $candidate): Builder
    {
        return RecruitmentInterview::query()
            ->whereHas('application', fn (Builder $query) => $query->whereBelongsTo($candidate, 'user'))
            ->with(self::RELATIONS);
    }
}
