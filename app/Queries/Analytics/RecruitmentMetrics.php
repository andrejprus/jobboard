<?php

namespace App\Queries\Analytics;

use App\Enums\Notifications\CandidateActivityKind;
use App\Enums\Applications\ApplicationStatus;
use App\Enums\Reports\RecruitmentReportGroup;

use App\Queries\Applications\ApplicationQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class RecruitmentMetrics
{
    private const STATUS = "CASE WHEN applications.withdrawn_at IS NOT NULL THEN 'withdrawn' ELSE COALESCE(cases.public_status, applications.status) END";

    public function __construct(private RecruitmentScope $scope, private array $filters) {}

    public function summary(string $ability = CompanyAccess::ANALYTICS_VIEW): array
    {
        $jobs = $this->scope->jobs($ability)->when(! empty($this->filters['job_id']), fn ($query) => $query->whereKey($this->filters['job_id']));
        $apps = $this->cohort($ability);
        $current = (clone $apps)->select([])->selectRaw(self::STATUS.' AS current_status, COUNT(*) AS quantity')
            ->groupBy('current_status')->pluck('quantity', 'current_status');
        $jobIds = $jobs->select('job_listings.id');
        $applicationIds = (clone $apps)->select('applications.id');
        $transitions = DB::table('recruitment_stage_transitions')->where('company_id', $this->scope->company->id)
            ->whereIn('application_id', $applicationIds);
        $progress = (clone $transitions)->whereNotNull('public_status')
            ->groupBy('public_status')->selectRaw('public_status, COUNT(DISTINCT application_id) AS quantity')
            ->pluck('quantity', 'public_status');
        $total = (int) $current->sum();
        $offs = (int) $progress->get('offer', 0);
        $accepted = (clone $transitions)->where('public_status', 'offer_accepted')
            ->whereIn('application_id', (clone $transitions)->where('public_status', 'offer')->select('application_id'))
            ->distinct()->count('application_id');
        $firstHire = (clone $transitions)->where('public_status', 'hired')->groupBy('application_id')
            ->selectRaw('application_id, MIN(created_at) AS occurred_at');
        $firstResponse = (clone $transitions)->whereIn('public_status', ['viewed', 'reviewed', 'interview', 'offer', 'offer_accepted', 'hired', 'rejected'])
            ->groupBy('application_id')->selectRaw('application_id, MIN(created_at) AS occurred_at');
        $interviews = DB::table('recruitment_interviews')->where('company_id', $this->scope->company->id)->whereIn('application_id', $applicationIds)
            ->whereNotIn('status', ['cancelled', 'declined']);
        $interviewed = (clone $interviews)->where('status', 'completed')->distinct()->count('application_id');
        $views = (! empty($this->filters['from']) || ! empty($this->filters['to'])) ? null : (int) (clone $jobs)->sum('views_count');
        $favorites = $this->period(DB::table('candidate_favorites')->whereIn('job_id', $jobIds), 'created_at')->count();
        $hires = (int) $current->get('hired', 0);

        return [
            'active_jobs' => (clone $jobs)->available()->count(),
            'jobs' => (clone $jobs)->count(),
            'views' => $views,
            'saves' => $favorites,
            'applications' => $total,
            'new_applications' => (int) $current->get('pending', 0),
            'candidates' => (clone $apps)->distinct()->count('applications.user_id'),
            'interviews' => (clone $interviews)->where('starts_at', '>=', now())->count(),
            'offers' => $offs,
            'accepted_offers' => $accepted,
            'hires' => $hires,
            'rejections' => (int) $current->get('rejected', 0),
            'time_to_hire_days' => $this->duration($firstHire, 1),
            'time_to_fill_days' => $this->fillTime($applicationIds),
            'response_hours' => $this->duration($firstResponse, 24),
            'application_conversion_rate' => self::rate($total, $views),
            'interview_conversion_rate' => self::rate($interviewed, $total),
            'offer_acceptance_rate' => self::rate($accepted, $offs),
            'hire_conversion_rate' => self::rate($hires, $total),
        ];
    }

    public function grouped(RecruitmentReportGroup $group): array
    {
        $apps = $this->cohort(CompanyAccess::ANALYTICS_VIEW);
        $expression = match ($group) {
            RecruitmentReportGroup::Month => "strftime('%Y-%m', applications.created_at)",
            RecruitmentReportGroup::Job => 'job_listings.title',
            RecruitmentReportGroup::Source => "CASE WHEN EXISTS (SELECT 1 FROM candidate_activity_events AS invitation
                  WHERE invitation.kind = ?
                  AND invitation.user_id = applications.user_id
                  AND invitation.subject_id = applications.job_id
                  AND invitation.company_id = job_listings.company_id
                  AND invitation.created_at <= applications.created_at) THEN 'Invitation' ELSE 'Unattributed' END",
            RecruitmentReportGroup::Summary => throw new \LogicException('Summary uses summary()'),
        };

        return $apps->select([])->join('job_listings', 'job_listings.id', '=', 'applications.job_id')
            ->selectRaw($expression.' AS label, COUNT(*) AS applications',
                $group === RecruitmentReportGroup::Source ? [CandidateActivityKind::ApplicationInvite->value] : [])
            ->selectRaw('SUM(CASE WHEN '.self::STATUS.' = ? THEN 1 ELSE 0 END) AS hires', [ApplicationStatus::Hired->value])
            ->selectRaw('SUM(CASE WHEN '.self::STATUS.' = ? THEN 1 ELSE 0 END) AS rejections', [ApplicationStatus::Rejected->value])
            ->groupBy('label')->when($group === RecruitmentReportGroup::Job, fn (Builder $query) => $query->groupBy('job_listings.id'))
            ->orderByDesc($group === RecruitmentReportGroup::Month ? 'label' : 'applications')
            ->limit(100)->get()->map(fn (object $row) => (array) $row)->all();
    }

    public function recruiterActivity(): array
    {
        $applications = $this->cohort(CompanyAccess::ANALYTICS_VIEW)->select('applications.id');

        return $this->period(DB::table('recruitment_stage_transitions as steps')
            ->leftJoin('users', 'users.id', '=', 'steps.actor_id')
            ->where('steps.company_id', $this->scope->company->id)->whereIn('steps.application_id', $applications), 'steps.created_at')
            ->selectRaw('users.name AS label, COUNT(*) AS changes')->groupBy('steps.actor_id', 'users.name')
            ->orderByDesc('changes')->limit(20)->get()->map(fn (object $row) => (array) $row)->all();
    }

    private function cohort(string $ability): Builder
    {
        return $this->period(ApplicationQuery::withCases($this->scope, $ability)->toBase()
            ->when(! empty($this->filters['job_id']), fn ($query) => $query->where('applications.job_id', $this->filters['job_id'])),
            'applications.created_at');
    }

    private function period(Builder $query, string $column): Builder
    {
        return $query
            ->when(! empty($this->filters['from']), fn (Builder $query) => $query->where($column, '>=', $this->filters['from'].' 00:00:00'))
            ->when(! empty($this->filters['to']), fn (Builder $query) => $query->where($column, '<=', $this->filters['to'].' 23:59:59'));
    }

    private function duration(Builder $events, int $multiplier): ?float
    {
        $average = DB::query()->fromSub($events, 'events')->join('applications', 'applications.id', '=', 'events.application_id')
            ->selectRaw('AVG(MAX(julianday(events.occurred_at) - julianday(applications.created_at), 0)) AS elapsed')
            ->first()->elapsed;

        return $average === null ? null : round((float) $average * $multiplier, 1);
    }

    private function fillTime(Builder $applicationIds): ?float
    {
        $confirmed = DB::table('recruitment_stage_transitions as steps')->join('applications', 'applications.id', '=', 'steps.application_id')
            ->whereIn('applications.id', $applicationIds)->where('steps.public_status', 'hired')
            ->where('steps.company_id', $this->scope->company->id)
            ->groupBy('applications.job_id', 'applications.id')
            ->selectRaw('applications.job_id, MIN(steps.created_at) AS hired_at');
        $ranked = DB::query()->fromSub($confirmed, 'confirmed')
            ->selectRaw('job_id, hired_at, ROW_NUMBER() OVER (PARTITION BY job_id ORDER BY hired_at) AS position');
        $average = DB::query()->fromSub($ranked, 'hires')
            ->join('job_listings', 'job_listings.id', '=', 'hires.job_id')
            ->leftJoin('recruitment_job_details as details', 'details.job_id', '=', 'hires.job_id')
            ->whereRaw('hires.position = COALESCE(details.openings, 1)')
            ->whereNotNull('job_listings.published_at')
            ->selectRaw('AVG(MAX(julianday(hires.hired_at) - julianday(job_listings.published_at), 0)) AS elapsed')
            ->first()->elapsed;

        return $average === null ? null : round((float) $average, 1);
    }

    private static function rate(int $numerator, ?int $denominator): ?float
    {
        return $denominator ? round(100 * $numerator / $denominator, 1) : null;
    }
}
