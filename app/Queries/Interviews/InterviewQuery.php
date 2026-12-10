<?php

namespace App\Queries\Interviews;

use App\Enums\Interviews\InterviewStatus;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class InterviewQuery
{
    public const RELATIONS = ['application.job.company:id,name', 'application.job:id,company_id,title'];

    public const EMPLOYER_RELATIONS = [...self::RELATIONS, 'interviewers:id,name'];

    /** @return LengthAwarePaginator<int, RecruitmentInterview> */
    public function employerPage(RecruitmentScope $scope, array $filters): LengthAwarePaginator
    {
        $zone = $filters['view_timezone'] ?? 'UTC';

        return $this->calendarScope($scope, $filters)
            ->with('interviewers:id,name')
            ->when(! empty($filters['organizer_id']), fn ($query) => $query->where('organizer_id', $filters['organizer_id']))
            ->when(isset($filters['from']), fn ($query) => $query->where('starts_at', '>=', CarbonImmutable::parse($filters['from'], $zone)->utc()))
            ->when(isset($filters['to']), fn ($query) => $query->where('starts_at', '<', CarbonImmutable::parse($filters['to'], $zone)->addDay()->utc()))
            ->orderByRaw('CASE WHEN starts_at >= ? THEN 0 ELSE 1 END', [now()])
            ->orderBy('starts_at')->orderBy('id')->paginate(30, page: (int) ($filters['page'] ?? 1));
    }

    public function calendar(RecruitmentScope $scope, array $filters): array
    {
        $month = CarbonImmutable::parse($filters['month'].'-01', $filters['view_timezone'] ?? 'UTC');
        $query = $this->calendarScope($scope, $filters)->toBase()
            ->whereNotIn('status', [InterviewStatus::Cancelled->value, InterviewStatus::Declined->value])
            ->where('starts_at', '>=', $month->utc())->where('starts_at', '<', $month->addMonth()->utc());
        $dates = [];
        for ($offset = 0; $offset < $month->daysInMonth; $offset++) {
            $date = $month->addDays($offset);
            $dates[] = $date->toDateString();
            $query->selectRaw("COUNT(CASE WHEN starts_at >= ? AND starts_at < ? THEN 1 END) AS day_$offset",
                [$date->utc(), $date->addDay()->utc()]);
        }
        $counts = $query->first();

        return array_values(array_filter(array_map(fn (string $date, int $offset) => [
            'date' => $date, 'count' => (int) ($counts->{"day_$offset"} ?? 0),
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

    /** @return LengthAwarePaginator<int, \stdClass> */
    public function history(RecruitmentScope $scope, int $interview, int $page): LengthAwarePaginator
    {
        abort_unless($this->companyInterviews($scope, CompanyAccess::APPLICATIONS_VIEW)->whereKey($interview)->exists(), 404);

        return DB::table('recruitment_activities as activity')->where('activity.company_id', $scope->company->id)
            ->where('activity.subject_type', 'interview')->where('activity.subject_id', $interview)
            ->leftJoin('users as actors', 'actors.id', '=', 'activity.actor_id')->latest('activity.id')
            ->paginate(20, ['activity.id', 'activity.action', 'activity.details', 'activity.created_at', 'actors.name as actor'], page: $page);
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

    public function candidateInterviews(User $candidate): Builder
    {
        return RecruitmentInterview::query()
            ->whereHas('application', fn (Builder $query) => $query->whereBelongsTo($candidate, 'user'))
            ->with(self::RELATIONS);
    }
}
