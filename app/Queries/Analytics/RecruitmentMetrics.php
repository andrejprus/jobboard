<?php

namespace App\Queries\Analytics;

use App\Enums\Applications\ApplicationStatus;
use App\Enums\Notifications\CandidateActivityKind;
use App\Enums\Reports\RecruitmentReportGroup;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\Favorites\CandidateFavorite;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\CandidateActivityEvent;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

final readonly class RecruitmentMetrics
{
    /** @param array{job_id?: int, from?: string, to?: string} $filters */
    public function __construct(private RecruitmentScope $scope, private array $filters) {}

    public function summary(string $ability = CompanyAccess::ANALYTICS_VIEW): array
    {
        $jobs = $this->scope->jobs($ability)->when(! empty($this->filters['job_id']), fn (Builder $query) => $query->whereKey($this->filters['job_id']));
        $apps = $this->cohort($ability);
        $applicationIds = (clone $apps)->select($apps->getModel()->getQualifiedKeyName());
        $transitions = $this->transitions()->whereIn('application_id', $applicationIds);
        $offers = (clone $transitions)->where('public_status', ApplicationStatus::Offer);
        $offered = (clone $offers)->distinct()->count('application_id');
        $accepted = (clone $transitions)->where('public_status', ApplicationStatus::OfferAccepted)
            ->whereIn('application_id', $offers->select('application_id'))->distinct()->count('application_id');
        $interviews = RecruitmentInterview::query()->where('company_id', $this->scope->company->id)->whereIn('application_id', $applicationIds)
            ->whereNotIn('status', ['cancelled', 'declined']);
        $interviewed = (clone $interviews)->where('status', 'completed')->distinct()->count('application_id');
        $views = (! empty($this->filters['from']) || ! empty($this->filters['to'])) ? null : (int) (clone $jobs)->sum('views_count');
        $favorites = $this->period(CandidateFavorite::query()->whereIn('job_id', (clone $jobs)->select('id')), 'created_at')->count();
        $hires = self::inStatus(clone $apps, [ApplicationStatus::Hired])->count();
        $total = (clone $apps)->count();

        return [
            'active_jobs' => (clone $jobs)->available()->count(),
            'jobs' => $jobs->count(),
            'views' => $views,
            'saves' => $favorites,
            'applications' => $total,
            'new_applications' => self::inStatus(clone $apps, [ApplicationStatus::Pending])->count(),
            'candidates' => (clone $apps)->distinct()->count('user_id'),
            'interviews' => $interviews->where('starts_at', '>=', now())->count(),
            'offers' => $offered,
            'accepted_offers' => $accepted,
            'hires' => $hires,
            'rejections' => self::inStatus(clone $apps, [ApplicationStatus::Rejected])->count(),
            ...$this->durations($apps, $total),
            'application_conversion_rate' => self::rate($total, $views),
            'interview_conversion_rate' => self::rate($interviewed, $total),
            'offer_acceptance_rate' => self::rate($accepted, $offered),
            'hire_conversion_rate' => self::rate($hires, $total),
        ];
    }

    /** @return list<array{label: string, applications: int, hires: int, rejections: int}> */
    public function grouped(RecruitmentReportGroup $group): array
    {
        $apps = $this->cohort(CompanyAccess::ANALYTICS_VIEW);

        return match ($group) {
            RecruitmentReportGroup::Month => $this->groupedByMonth($apps),
            RecruitmentReportGroup::Job => $this->groupedByJob(),
            RecruitmentReportGroup::Source => $this->groupedBySource($apps),
            RecruitmentReportGroup::Summary => throw new LogicException('Summary uses summary()'),
        };
    }

    /** @param Builder<Application> $apps */
    private function groupedByMonth(Builder $apps): array
    {
        $groups = [];
        $applications = $apps->select(['id', 'created_at', 'withdrawn_at', 'status'])
            ->withAggregate('recruitmentCase as public_status', 'public_status')
            ->latest('created_at')->latest('id');
        foreach ($applications->lazy(500) as $application) {
            $label = $application->created_at->format('Y-m');
            if (! isset($groups[$label])) {
                if (count($groups) === 100) {
                    break;
                }
                $groups[$label] = ['label' => $label, 'applications' => 0, 'hires' => 0, 'rejections' => 0];
            }
            $status = $application->withdrawn_at === null ? $application->recruitmentStatus() : ApplicationStatus::Withdrawn;
            $groups[$label]['applications']++;
            $groups[$label]['hires'] += (int) ($status === ApplicationStatus::Hired);
            $groups[$label]['rejections'] += (int) ($status === ApplicationStatus::Rejected);
        }

        return array_values($groups);
    }

    private function groupedByJob(): array
    {
        return $this->scope->jobs(CompanyAccess::ANALYTICS_VIEW)->select(['id', 'title'])
            ->when(! empty($this->filters['job_id']), fn (Builder $query) => $query->whereKey($this->filters['job_id']))
            ->whereHas('applications', fn (Builder $apps) => $this->period($apps, 'created_at'))
            ->withCount([
                'applications' => $this->jobCohort(...),
                'applications as hires' => $this->jobHires(...),
                'applications as rejections' => $this->jobRejections(...),
            ])
            ->orderByDesc('applications_count')->orderBy('title')->orderBy('id')->limit(100)->get()
            ->map(static fn (JobListing $job): array => [
                'label' => $job->title, 'applications' => (int) $job->applications_count,
                'hires' => (int) $job->getAttribute('hires'), 'rejections' => (int) $job->getAttribute('rejections'),
            ])->all();
    }

    /** @param Builder<Application> $apps */
    private function jobCohort(Builder $apps): void
    {
        $this->period($apps, 'created_at');
    }

    /** @param Builder<Application> $apps */
    private function jobHires(Builder $apps): void
    {
        self::inStatus($this->period($apps, 'created_at'), [ApplicationStatus::Hired]);
    }

    /** @param Builder<Application> $apps */
    private function jobRejections(Builder $apps): void
    {
        self::inStatus($this->period($apps, 'created_at'), [ApplicationStatus::Rejected]);
    }

    /** @param Builder<Application> $apps */
    private function groupedBySource(Builder $apps): array
    {
        $application = $apps->getModel();
        $source = new CandidateActivityEvent;
        $invitation = CandidateActivityEvent::query()->select($source->getQualifiedKeyName())
            ->where('kind', CandidateActivityKind::ApplicationInvite)
            ->where('company_id', $this->scope->company->id)
            ->whereColumn($source->qualifyColumn('user_id'), $application->qualifyColumn('user_id'))
            ->whereColumn($source->qualifyColumn('subject_id'), $application->qualifyColumn('job_id'))
            ->whereColumn($source->qualifyColumn('created_at'), '<=', $application->qualifyColumn('created_at'));

        return collect([
            $this->sourceMetrics('Invitation', (clone $apps)->whereExists($invitation)),
            $this->sourceMetrics('Unattributed', (clone $apps)->whereNotExists($invitation)),
        ])->filter()->sortByDesc('applications')->values()->all();
    }

    /** @param Builder<Application> $apps */
    private function sourceMetrics(string $label, Builder $apps): ?array
    {
        $count = (clone $apps)->count();

        return $count === 0 ? null : [
            'label' => $label, 'applications' => $count,
            'hires' => self::inStatus(clone $apps, [ApplicationStatus::Hired])->count(),
            'rejections' => self::inStatus($apps, [ApplicationStatus::Rejected])->count(),
        ];
    }

    public function recruiterActivity(): array
    {
        $applications = $this->cohort(CompanyAccess::ANALYTICS_VIEW)->select((new Application)->getQualifiedKeyName());
        $constrain = fn (Builder $steps): Builder => $this->period($steps->where('company_id', $this->scope->company->id)
            ->whereIn('application_id', $applications), 'created_at');
        $rows = User::query()->select(['id', 'name'])->whereHas('recruitmentStageTransitions', $constrain)
            ->withCount(['recruitmentStageTransitions as changes' => $constrain])
            ->orderByDesc('changes')->orderBy('id')->limit(20)->get()
            ->map(static fn (User $actor): array => ['label' => $actor->name, 'changes' => (int) $actor->getAttribute('changes')]);
        $unassigned = $constrain(RecruitmentStageTransition::query())->whereNull('actor_id')->count();

        return $rows->concat($unassigned > 0 ? [['label' => null, 'changes' => $unassigned]] : [])
            ->sortByDesc('changes')->take(20)->values()->all();
    }

    /** @return Builder<Application> */
    private function cohort(string $ability): Builder
    {
        return $this->period($this->scope->applications($ability)
            ->when(! empty($this->filters['job_id']), fn (Builder $query) => $query->where('job_id', $this->filters['job_id'])), 'created_at');
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function period(Builder $query, string $column): Builder
    {
        return $query
            ->when(! empty($this->filters['from']), fn (Builder $matches) => $matches->where($column, '>=', $this->filters['from'].' 00:00:00'))
            ->when(! empty($this->filters['to']), fn (Builder $matches) => $matches->where($column, '<=', $this->filters['to'].' 23:59:59'));
    }

    /** @return Builder<RecruitmentStageTransition> */
    private function transitions(): Builder
    {
        return RecruitmentStageTransition::query()->where('company_id', $this->scope->company->id);
    }

    /**
     * @param  Builder<Application>  $apps
     * @param  list<ApplicationStatus>  $statuses
     * @return Builder<Application>
     */
    public static function inStatus(Builder $apps, array $statuses): Builder
    {
        return $apps->whereNull('withdrawn_at')->where(fn (Builder $query) => $query
            ->whereHas('recruitmentCase', fn (Builder $case) => $case->whereIn('public_status', $statuses))
            ->orWhere(fn (Builder $legacy) => $legacy->whereIn('status', $statuses)
                ->whereDoesntHave('recruitmentCase', fn (Builder $case) => $case->whereNotNull('public_status'))));
    }

    /** @param Builder<Application> $apps */
    private function durations(Builder $apps, int $total): array
    {
        $hire = $this->transitionScope([ApplicationStatus::Hired]);
        $response = $this->transitionScope([
            ApplicationStatus::Viewed, ApplicationStatus::Reviewed, ApplicationStatus::Interview, ApplicationStatus::Offer,
            ApplicationStatus::OfferAccepted, ApplicationStatus::Hired, ApplicationStatus::Rejected,
        ]);

        $applications = (clone $apps)->select('id', 'job_id', 'created_at')
            ->whereHas('stageTransitions', $response)
            ->withMin(['stageTransitions as first_response_at' => $response, 'stageTransitions as first_hired_at' => $hire], 'created_at')
            ->with(['job:id,company_id,published_at', 'job.recruitmentDetail:job_id,company_id,openings'])
            ->orderBy('job_id')->orderBy('first_hired_at')->orderBy('id');

        $hireSeconds = $hired = $responseSeconds = $responded = $fillSeconds = $filled = 0;
        $jobId = null;
        $hirePosition = 0;
        foreach ($applications->lazy(500) as $application) {
            if ($jobId !== $application->job_id) {
                $jobId = $application->job_id;
                $hirePosition = 0;
            }
            $submitted = $application->created_at->getTimestamp();
            $responseSeconds += max(CarbonImmutable::parse($application->getAttribute('first_response_at'))->getTimestamp() - $submitted, 0);
            $responded++;
            $firstHiredAt = $application->getAttribute('first_hired_at');
            if ($firstHiredAt === null) {
                continue;
            }

            $occurred = CarbonImmutable::parse($firstHiredAt)->getTimestamp();
            $hireSeconds += max($occurred - $submitted, 0);
            $hired++;
            $hirePosition++;
            $job = $application->job;
            if ($job instanceof JobListing && $job->getRawOriginal('published_at') !== null
                && $hirePosition === (int) ($job->recruitmentDetail->openings ?? 1)) {
                $fillSeconds += max($occurred - CarbonImmutable::parse($job->getRawOriginal('published_at'))->getTimestamp(), 0);
                $filled++;
            }
        }

        return [
            'time_to_hire_days' => $hired === 0 ? null : round($hireSeconds / $hired / 86400, 1),
            'time_to_fill_days' => $filled === 0 ? null : round($fillSeconds / $filled / 86400, 1),
            'response_hours' => $responded === 0 ? null : round($responseSeconds / $responded / 3600, 1),
            'application_response_rate' => self::rate($responded, $total),
        ];
    }

    /**
     * @param  list<ApplicationStatus>  $statuses
     * @return \Closure(Builder<RecruitmentStageTransition>): Builder<RecruitmentStageTransition>
     */
    private function transitionScope(array $statuses): \Closure
    {
        return fn (Builder $transitions): Builder => $transitions->where('company_id', $this->scope->company->id)->whereIn('public_status', $statuses);
    }

    private static function rate(int $numerator, ?int $denominator): ?float
    {
        return $denominator ? round(100 * $numerator / $denominator, 1) : null;
    }
}
