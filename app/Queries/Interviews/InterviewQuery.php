<?php

namespace App\Queries\Interviews;

use App\Enums\Interviews\InterviewStatus;
use App\Models\Applications\Application;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Notifications\RecruitmentActivity;
use App\Models\Users\User;
use App\Queries\Avatars\VisibleAvatar;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final class InterviewQuery
{
    public const RELATIONS = ['application.job.company:id,name', 'application.job:id,company_id,title'];

    public const EMPLOYER_RELATIONS = [...self::RELATIONS, 'interviewers:id,name,role,is_admin,is_demo,avatar_asset_id'];

    /** @return LengthAwarePaginator<int, RecruitmentInterview> */
    public function employerPage(RecruitmentScope $scope, array $filters): LengthAwarePaginator
    {
        $zone = $filters['view_timezone'] ?? 'UTC';

        $visible = VisibleAvatar::candidates($scope->actor, $scope->company)->select((new User)->qualifyColumn('id'));

        return $this->calendarScope($scope, $filters)
            ->with(['interviewers:id,name,role,is_admin,is_demo,avatar_asset_id', 'application.user:id,name'])
            ->withExists(['application as avatar_visible' => static fn (Builder $applications) => $applications->whereIn('user_id', $visible)])
            ->when(! empty($filters['organizer_id']), fn ($query) => $query->where('organizer_id', $filters['organizer_id']))
            ->when(isset($filters['from']), fn ($query) => $query->where('starts_at', '>=', CarbonImmutable::parse($filters['from'], $zone)->utc()))
            ->when(isset($filters['to']), fn ($query) => $query->where('starts_at', '<', CarbonImmutable::parse($filters['to'], $zone)->addDay()->utc()))
            ->withExists(['ownInterview as upcoming' => static fn (Builder $interview) => $interview->where('starts_at', '>=', now())])
            ->orderByDesc('upcoming')
            ->orderBy('starts_at')->orderBy('id')->paginate(30, page: (int) ($filters['page'] ?? 1));
    }

    public function calendar(RecruitmentScope $scope, array $filters): array
    {
        $month = CarbonImmutable::parse($filters['month'].'-01', $filters['view_timezone'] ?? 'UTC');
        $query = $this->calendarScope($scope, $filters)->forHiringMetrics();
        $dates = [];
        $aggregates = [];
        for ($offset = 0; $offset < $month->daysInMonth; $offset++) {
            $date = $month->addDays($offset);
            $dates[] = $date->toDateString();
            $aggregates["interviews as day_$offset"] = static fn (Builder $day) => $day
                ->mergeConstraintsFrom($query)
                ->where('starts_at', '>=', $date->utc())->where('starts_at', '<', $date->addDay()->utc());
        }
        $company = $scope->company->loadCount($aggregates);

        return array_values(array_filter(array_map(fn (string $date, int $offset) => [
            'date' => $date, 'count' => (int) $company->getAttribute("day_$offset"),
        ], $dates, array_keys($dates)), fn (array $day) => $day['count'] > 0));
    }

    /** @return Builder<RecruitmentInterview> */
    private function calendarScope(RecruitmentScope $scope, array $filters): Builder
    {
        return $this->companyInterviews($scope, CompanyAccess::APPLICATIONS_VIEW)
            ->when(isset($filters['application_id']), fn (Builder $query) => $query->where('application_id', $filters['application_id']))
            ->when(isset($filters['participant_id']), fn (Builder $query) => $query->where(fn (Builder $participants) => $participants
                ->where('organizer_id', $filters['participant_id'])
                ->orWhereHas('interviewers', fn (Builder $users) => $users->whereKey($filters['participant_id']))));
    }

    /** @return LengthAwarePaginator<int, RecruitmentInterview> */
    public function candidatePage(User $candidate, array $filters): LengthAwarePaginator
    {
        return $this->candidateInterviews($candidate)
            ->when(isset($filters['application_id']), fn (Builder $query) => $query->where('application_id', $filters['application_id']))
            ->when(isset($filters['interview_id']), fn (Builder $query) => $query->whereKey($filters['interview_id']))
            ->latest('starts_at')->paginate(30, page: (int) ($filters['page'] ?? 1));
    }

    /** @return LengthAwarePaginator<int, RecruitmentActivity> */
    public function history(RecruitmentScope $scope, int $interview, int $page): LengthAwarePaginator
    {
        abort_unless($this->companyInterviews($scope, CompanyAccess::APPLICATIONS_VIEW)->whereKey($interview)->exists(), 404);

        return RecruitmentActivity::query()->where('company_id', $scope->company->id)
            ->where('subject_type', 'interview')->where('subject_id', $interview)
            ->withAggregate('actor as actor_name', 'name')->latest('id')->paginate(20, page: $page);
    }

    /** @return Collection<int, RecruitmentInterview> */
    public function candidateApplicationPreview(User $candidate, int $application, int $company): Collection
    {
        $now = now();

        $query = $this->candidateInterviews($candidate)->without(self::RELATIONS)
            ->where('application_id', $application)->where('company_id', $company);
        $upcoming = (clone $query)->where('starts_at', '>=', $now)->orderBy('starts_at')->orderByDesc('id')
            ->limit(3)->get(['id', 'status', 'starts_at']);
        $remaining = 3 - $upcoming->count();

        return $remaining === 0 ? $upcoming : $upcoming->merge(
            $query->where('starts_at', '<', $now)->latest('starts_at')->orderByDesc('id')
                ->limit($remaining)->get(['id', 'status', 'starts_at'])
        );
    }

    /** @return Builder<RecruitmentInterview> */
    public function companyInterviews(RecruitmentScope $scope, string $ability): Builder
    {
        return RecruitmentInterview::query()->where('company_id', $scope->company->id)
            ->whereIn('application_id', $scope->applications($ability)->select((new Application)->qualifyColumn('id')))
            ->with(self::RELATIONS);
    }

    public function upcomingCount(RecruitmentScope $scope): int
    {
        return $this->companyInterviews($scope, CompanyAccess::APPLICATIONS_VIEW)
            ->whereIn('status', InterviewStatus::UPCOMING)
            ->where('starts_at', '>=', now())->count();
    }

    /** @return Collection<int, RecruitmentInterview> */
    public function upcomingForApplication(RecruitmentScope $scope, int $application): Collection
    {
        return $this->companyInterviews($scope, CompanyAccess::APPLICATIONS_VIEW)->without(self::RELATIONS)
            ->where('application_id', $application)->whereIn('status', InterviewStatus::UPCOMING)
            ->where('starts_at', '>=', now())->orderBy('starts_at')->orderBy('id')
            ->limit(10)->get(['id', 'status', 'starts_at', 'ends_at', 'format']);
    }

    /** @return Builder<RecruitmentInterview> */
    public function candidateInterviews(User $candidate): Builder
    {
        return RecruitmentInterview::query()
            ->whereHas('application', fn (Builder $query) => $query->whereBelongsTo($candidate, 'user'))
            ->with(self::RELATIONS);
    }
}
