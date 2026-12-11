<?php

namespace App\Queries\Analytics;

use App\Enums\Applications\ApplicationStatus;
use App\Enums\Jobs\JobLifecycle;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\RecruitmentActivity;
use App\Queries\Applications\ApplicationQuery;
use App\Queries\Interviews\InterviewQuery;
use App\Queries\Messaging\ConversationInbox;
use App\Queries\Tasks\RecruitmentTasks;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Jobs\JobDrafts;
use App\Services\Recruitment\RecruitmentScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final readonly class EmployerDashboardQuery
{
    public function __construct(
        private ApplicationQuery $applications,
        private InterviewQuery $interviews,
        private ConversationInbox $inbox,
        private RecruitmentTasks $tasks,
    ) {}

    public function read(RecruitmentScope $scope): array
    {
        $membership = CompanyAccess::isOwner($scope->actor, $scope->company)
            ? null : CompanyAccess::membership($scope->actor, $scope->company);
        $access = CompanyAccess::summary($scope->actor, $scope->company, $membership);
        $abilities = $access['abilities'];
        $canView = in_array(CompanyAccess::APPLICATIONS_VIEW, $abilities, true);
        $canViewOffers = in_array(CompanyAccess::OFFERS_VIEW, $abilities, true);
        $canViewAnalytics = in_array(CompanyAccess::ANALYTICS_VIEW, $abilities, true);
        $metrics = $canView && $canViewAnalytics && $canViewOffers
            ? (new RecruitmentMetrics($scope, []))->summary(CompanyAccess::APPLICATIONS_VIEW)
            : null;

        return [
            'company' => $scope->company,
            'role' => $access['role'],
            'metrics' => $metrics,
            'latest_applications' => $canView ? $this->applications->recent($scope, 5) : [],
            'can_manage_jobs' => $access['can_create_jobs'],
            'vacancies' => in_array(CompanyAccess::JOBS_VIEW, $abilities, true) ? $this->vacancies($scope, $abilities) : null,
            'hiring' => $canView ? $this->hiring($scope, $canViewOffers) : null,
            'operations' => [
                'overdue_tasks' => in_array(CompanyAccess::TASKS_MANAGE, $abilities, true) ? $this->tasks->overdue($scope) : null,
                'unread_messages' => $this->inbox->unread($scope->actor, $scope->company->id, includeUnbound: false),
            ],
            'insights' => $canViewAnalytics ? $this->insights($scope) : null,
            'activity' => $canView ? $this->activity($scope, $abilities) : [],
        ];
    }

    private function vacancies(RecruitmentScope $scope, array $abilities): array
    {
        $jobs = $scope->jobs();
        $privateDrafts = in_array(CompanyAccess::JOBS_MANAGE, $abilities, true)
            ? new JobDrafts($scope->company, $scope->actor)->query()->where('status', 'draft')->whereNull('job_id')->count()
            : 0;

        return [
            'active' => (clone $jobs)->available()->count(),
            'draft' => (clone $jobs)->lifecycle(JobLifecycle::Draft)->count() + $privateDrafts,
            'paused' => (clone $jobs)->lifecycle(JobLifecycle::Paused)->count(),
            'closed' => $jobs->lifecycle(JobLifecycle::Closed)->count(),
        ];
    }

    private function hiring(RecruitmentScope $scope, bool $canViewOffers): array
    {
        $applications = $scope->applications()->whereNull('withdrawn_at');
        $outsideShortlist = fn (Builder $query): Builder => $query->whereDoesntHave('recruitmentCase',
            fn (Builder $case) => $case->where('stage_key', 'shortlist'));
        $offers = $canViewOffers ? RecruitmentOffer::query()
            ->where('company_id', $scope->company->id)->whereNotNull('sent_at')
            ->whereIn('application_id', $scope->applications(CompanyAccess::OFFERS_VIEW)->select((new Application)->getQualifiedKeyName()))
            ->distinct()->count('application_id') : null;

        return [
            'new_applications' => RecruitmentMetrics::inStatus($outsideShortlist(clone $applications), [ApplicationStatus::Pending])->count(),
            'reviewing' => RecruitmentMetrics::inStatus($outsideShortlist(clone $applications), [ApplicationStatus::Viewed, ApplicationStatus::Reviewed])->count(),
            'shortlisted' => (clone $applications)->where(fn (Builder $query) => $query->whereRelation('recruitmentCase', 'stage_key', 'shortlist')
                ->orWhere(fn (Builder $other) => RecruitmentMetrics::inStatus($other, [ApplicationStatus::Shortlisted])))->count(),
            'interviews' => $this->interviews->upcomingCount($scope),
            'offers' => $offers,
            'hired' => RecruitmentMetrics::inStatus($applications, [ApplicationStatus::Hired])->count(),
        ];
    }

    private function insights(RecruitmentScope $scope): array
    {
        $jobs = $scope->jobs(CompanyAccess::ANALYTICS_VIEW);
        $applications = $scope->applications(CompanyAccess::ANALYTICS_VIEW);
        $views = (int) (clone $jobs)->sum('views_count');
        $total = (clone $applications)->count();
        $trend = $this->trend(clone $applications, clone $jobs, $scope->company->id);

        $rows = $jobs->select(['id', 'title', 'views_count'])->withCount([
            'applications',
            'applications as hires' => fn (Builder $query) => RecruitmentMetrics::inStatus($query, [ApplicationStatus::Hired]),
        ])->orderByDesc('applications_count')->orderByDesc('views_count')->latest('id')->limit(5)->get();

        return [
            'application_conversion_rate' => self::conversion($total, $views),
            'trend' => $trend,
            'jobs' => $rows->map(static fn (JobListing $row): array => [
                'id' => $row->id, 'title' => $row->title, 'views' => (int) $row->views_count,
                'applications' => (int) $row->applications_count, 'hires' => (int) $row->getAttribute('hires'),
                'application_conversion_rate' => self::conversion((int) $row->applications_count, (int) $row->views_count),
            ])->all(),
        ];
    }

    /**
     * @param  Builder<Application>  $applications
     * @param  Builder<JobListing>  $jobs
     * @return list<array{month: string, applications: int, hires: int, publications: int}>
     */
    private function trend(Builder $applications, Builder $jobs, int $companyId): array
    {
        $now = CarbonImmutable::now();
        $start = $now->startOfMonth()->subMonths(5);
        $trend = [];
        for ($offset = 0; $offset < 6; $offset++) {
            $month = $start->addMonths($offset)->format('Y-m');
            $trend[$month] = ['month' => $month, 'applications' => 0, 'hires' => 0, 'publications' => 0];
        }

        $firstHire = RecruitmentStageTransition::query()->where('company_id', $companyId)
            ->where('public_status', ApplicationStatus::Hired)
            ->whereColumn('application_id', (new Application)->getQualifiedKeyName())
            ->select('created_at')->oldest('created_at')->limit(1);
        $hires = static fn (Builder $steps): Builder => $steps->where('company_id', $companyId)->where('public_status', ApplicationStatus::Hired);
        $applications = $applications->select(['id', 'created_at'])->addSelect(['first_hired_at' => $firstHire])
            ->where(fn (Builder $query) => $query->where('created_at', '>=', $start)->orWhere(fn (Builder $hired) => $hired
                ->whereHas('stageTransitions', fn (Builder $steps) => $hires($steps)->where('created_at', '>=', $start))
                ->whereDoesntHave('stageTransitions', fn (Builder $steps) => $hires($steps)->where('created_at', '<', $start))));

        foreach ($applications->lazyById(500) as $application) {
            $submitted = $application->created_at->format('Y-m');
            if (isset($trend[$submitted])) {
                $trend[$submitted]['applications']++;
            }
            $firstHiredAt = $application->getAttribute('first_hired_at');
            if ($firstHiredAt !== null) {
                $hired = CarbonImmutable::parse($firstHiredAt)->format('Y-m');
                if (isset($trend[$hired])) {
                    $trend[$hired]['hires']++;
                }
            }
        }

        foreach ($jobs->whereBetween('published_at', [$start, $now])->select('id', 'published_at')->lazyById(500) as $job) {
            $month = CarbonImmutable::parse($job->getRawOriginal('published_at'))->format('Y-m');
            $trend[$month]['publications']++;
        }

        return array_values($trend);
    }

    private static function conversion(int $applications, int $views): ?float
    {
        return $views === 0 ? null : round(100 * $applications / $views, 1);
    }

    private function activity(RecruitmentScope $scope, array $abilities): array
    {
        $companyId = $scope->company->id;
        $actors = $scope->company->members()->where('active', true)->select('user_id');
        $allowedActors = fn (Builder $query): Builder => $query->where('actor_id', $scope->company->user_id)->orWhereIn('actor_id', $actors);

        $stages = $this->transitions($scope, CompanyAccess::APPLICATIONS_VIEW)->where($allowedActors)
            ->with(['application:id,job_id', 'application.job:id,title', 'actor:id,name'])
            ->latest('created_at')->latest('id')->limit(8)->get()
            ->map(static fn (RecruitmentStageTransition $stage): array => [
                'kind' => 'stage', 'id' => $stage->id, 'subject_type' => 'application', 'subject_id' => $stage->application_id,
                'action' => null, 'stage' => $stage->to_stage, 'status' => $stage->public_status,
                'created_at' => $stage->created_at, 'actor' => $stage->actor?->name, 'job' => $stage->application?->job?->getAttribute('title'),
            ]);

        $events = RecruitmentActivity::query()->where('company_id', $companyId)->where($allowedActors)
            ->where(fn (Builder $visible) => $this->visibleActivity($visible, $scope, $abilities))
            ->with('actor:id,name')->latest('created_at')->latest('id')->limit(8)->get();
        $jobTitles = JobListing::query()->where('company_id', $companyId)
            ->whereKey($events->where('subject_type', 'job')->pluck('subject_id')->all())->pluck('title', 'id');
        $events = $events->map(static fn (RecruitmentActivity $event): array => [
            'kind' => 'event', 'id' => $event->id, 'subject_type' => $event->subject_type, 'subject_id' => $event->subject_id,
            'action' => $event->action, 'stage' => null, 'status' => null, 'created_at' => $event->created_at,
            'actor' => $event->actor?->name, 'job' => $event->subject_type === 'job' ? $jobTitles->get($event->subject_id) : null,
        ]);

        return $stages->concat($events)->sort(static fn (array $a, array $b): int => [$b['created_at'], $b['id'], $a['kind']] <=> [$a['created_at'], $a['id'], $b['kind']])
            ->take(8)->values()->all();
    }

    /** @param Builder<RecruitmentActivity> $visible */
    private function visibleActivity(Builder $visible, RecruitmentScope $scope, array $abilities): void
    {
        $applications = $scope->applications()->select((new Application)->getQualifiedKeyName());
        $visible->where(fn (Builder $events) => $events->where('subject_type', 'application')->whereIn('subject_id', $applications)
            ->whereIn('action', in_array(CompanyAccess::NOTES_VIEW, $abilities, true)
                ? ['application.assigned', 'scorecard.saved'] : ['application.assigned']))
            ->orWhere(fn (Builder $events) => $events->where('subject_type', 'interview')
                ->whereIn('subject_id', RecruitmentInterview::query()->where('company_id', $scope->company->id)
                    ->whereIn('application_id', $applications)->select('id')));

        $visible->when(in_array(CompanyAccess::OFFERS_VIEW, $abilities, true), fn (Builder $query) => $query
            ->orWhere(fn (Builder $events) => $events->where('subject_type', 'offer')
                ->whereIn('subject_id', RecruitmentOffer::query()->where('company_id', $scope->company->id)
                    ->whereIn('application_id', $scope->applications(CompanyAccess::OFFERS_VIEW)->select((new Application)->getQualifiedKeyName()))->select('id'))))
            ->when(in_array(CompanyAccess::JOBS_VIEW, $abilities, true), fn (Builder $query) => $query
                ->orWhere(fn (Builder $events) => $events->where('subject_type', 'job')->whereIn('subject_id', $scope->jobs()->select('id'))))
            ->when(in_array(CompanyAccess::TASKS_MANAGE, $abilities, true), fn (Builder $query) => $query
                ->orWhere(fn (Builder $events) => $events->where('subject_type', 'task')->whereIn('subject_id', $this->tasks->ids($scope))))
            ->when(in_array(CompanyAccess::TEAM_MANAGE, $abilities, true), fn (Builder $query) => $query->orWhere('subject_type', 'company_member'))
            ->when(in_array(CompanyAccess::COMPANY_MANAGE, $abilities, true), fn (Builder $query) => $query
                ->orWhere(fn (Builder $events) => $events->where('subject_type', 'company')->where('action', 'company.updated')))
            ->when(in_array(CompanyAccess::STAGES_MANAGE, $abilities, true), fn (Builder $query) => $query
                ->orWhere(fn (Builder $events) => $events->where('subject_type', 'company')->where('action', 'pipeline.stages_updated')));
    }

    /** @return Builder<RecruitmentStageTransition> */
    private function transitions(RecruitmentScope $scope, string $ability): Builder
    {
        return RecruitmentStageTransition::query()->where('company_id', $scope->company->id)
            ->whereIn('application_id', $scope->applications($ability)->select((new Application)->getQualifiedKeyName()));
    }
}
