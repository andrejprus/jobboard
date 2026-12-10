<?php

namespace App\Queries\Analytics;

use App\Queries\Applications\ApplicationQuery;
use App\Queries\Interviews\InterviewQuery;
use App\Queries\Messaging\ConversationInbox;
use App\Queries\Tasks\RecruitmentTasks;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Jobs\JobDrafts;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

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
        $available = (clone $jobs)->available()->count();
        $states = $jobs->toBase()->whereNull('archived_at')->selectRaw("
            SUM(CASE WHEN is_draft = 1 THEN 1 ELSE 0 END) AS drafts,
            SUM(CASE WHEN is_draft = 0 AND paused_at IS NOT NULL THEN 1 ELSE 0 END) AS paused,
            SUM(CASE WHEN is_draft = 0 AND paused_at IS NULL AND status = 'closed' THEN 1 ELSE 0 END) AS closed
        ")->first();
        $privateDrafts = in_array(CompanyAccess::JOBS_MANAGE, $abilities, true)
            ? new JobDrafts($scope->company, $scope->actor)->query()->where('status', 'draft')->whereNull('job_id')->count()
            : 0;

        return [
            'active' => $available,
            'draft' => (int) ($states->drafts ?? 0) + $privateDrafts,
            'paused' => (int) ($states->paused ?? 0),
            'closed' => (int) ($states->closed ?? 0),
        ];
    }

    private function hiring(RecruitmentScope $scope, bool $canViewOffers): array
    {
        $stages = ApplicationQuery::withCases($scope)->whereNull('applications.withdrawn_at')->toBase()
            ->select([])->selectRaw("
                SUM(CASE WHEN COALESCE(cases.public_status, applications.status) IN ('viewed', 'reviewed')
                    AND COALESCE(cases.stage_key, '') != 'shortlist' THEN 1 ELSE 0 END) AS reviewing,
                SUM(CASE WHEN cases.stage_key = 'shortlist'
                    OR COALESCE(cases.public_status, applications.status) = 'shortlisted' THEN 1 ELSE 0 END) AS shortlisted,
                SUM(CASE WHEN COALESCE(cases.public_status, applications.status) = 'pending'
                    AND COALESCE(cases.stage_key, '') != 'shortlist' THEN 1 ELSE 0 END) AS submitted,
                SUM(CASE WHEN COALESCE(cases.public_status, applications.status) = 'hired' THEN 1 ELSE 0 END) AS hired
            ")->first();
        $offers = $canViewOffers ? DB::table('recruitment_offers')
            ->where('company_id', $scope->company->id)->whereNotNull('sent_at')
            ->whereIn('application_id', $scope->applications(CompanyAccess::OFFERS_VIEW)->select('applications.id'))
            ->distinct()->count('application_id') : null;

        return [
            'new_applications' => (int) ($stages->submitted ?? 0),
            'reviewing' => (int) ($stages->reviewing ?? 0),
            'shortlisted' => (int) ($stages->shortlisted ?? 0),
            'interviews' => $this->interviews->upcomingCount($scope),
            'offers' => $offers,
            'hired' => (int) ($stages->hired ?? 0),
        ];
    }

    private function insights(RecruitmentScope $scope): array
    {
        $jobs = $scope->jobs(CompanyAccess::ANALYTICS_VIEW);
        $apps = ApplicationQuery::withCases($scope, CompanyAccess::ANALYTICS_VIEW)->toBase();
        $start = now()->startOfMonth()->subMonths(5);
        $applications = (clone $apps)->where('applications.created_at', '>=', $start)->select([])
            ->selectRaw("strftime('%Y-%m', applications.created_at) AS month, COUNT(*) AS applications, 0 AS hires, 0 AS publications")
            ->groupBy('month');
        $firstHires = $this->transitions($scope, CompanyAccess::ANALYTICS_VIEW)->where('steps.public_status', 'hired')
            ->selectRaw('steps.application_id, MIN(steps.created_at) AS hired_at')->groupBy('steps.application_id');
        $hires = DB::query()->fromSub($firstHires, 'first_hires')->where('hired_at', '>=', $start)
            ->selectRaw("strftime('%Y-%m', hired_at) AS month, 0 AS applications, COUNT(*) AS hires, 0 AS publications")->groupBy('month');
        $publications = (clone $jobs)->toBase()->whereBetween('job_listings.published_at', [$start, now()])->select([])
            ->selectRaw("strftime('%Y-%m', job_listings.published_at) AS month, 0 AS applications, 0 AS hires, COUNT(*) AS publications")
            ->groupBy('month');
        $events = DB::query()->fromSub($applications->unionAll($hires)->unionAll($publications), 'events')
            ->selectRaw('month, SUM(applications) AS applications, SUM(hires) AS hires, SUM(publications) AS publications')
            ->groupBy('month')->get()->keyBy('month');
        $trend = [];
        for ($offset = 0; $offset < 6; $offset++) {
            $month = $start->copy()->addMonths($offset)->format('Y-m');
            $trend[] = [
                'month' => $month, 'applications' => (int) ($events[$month]->applications ?? 0),
                'hires' => (int) ($events[$month]->hires ?? 0), 'publications' => (int) ($events[$month]->publications ?? 0),
            ];
        }

        $perJob = (clone $apps)->select([])->selectRaw("applications.job_id, COUNT(*) AS applications,
            SUM(CASE WHEN applications.withdrawn_at IS NULL AND COALESCE(cases.public_status, applications.status) = 'hired' THEN 1 ELSE 0 END) AS hires")
            ->groupBy('applications.job_id');
        $views = (int) (clone $jobs)->sum('views_count');
        $total = (clone $apps)->count();
        $rows = $jobs->toBase()->leftJoinSub($perJob, 'performance', 'performance.job_id', '=', 'job_listings.id')
            ->selectRaw('job_listings.id, job_listings.title, job_listings.views_count AS views, COALESCE(performance.applications, 0) AS applications, COALESCE(performance.hires, 0) AS hires')
            ->orderByDesc('applications')->orderByDesc('views')->orderByDesc('job_listings.id')->limit(5)->get();

        return [
            'application_conversion_rate' => self::conversion($total, $views),
            'trend' => $trend,
            'jobs' => $rows->map(static fn (object $row): array => [
                'id' => (int) $row->id, 'title' => $row->title, 'views' => (int) $row->views,
                'applications' => (int) $row->applications, 'hires' => (int) $row->hires,
                'application_conversion_rate' => self::conversion((int) $row->applications, (int) $row->views),
            ])->all(),
        ];
    }

    private static function conversion(int $applications, int $views): ?float
    {
        return $views === 0 ? null : round(100 * $applications / $views, 1);
    }

    private function activity(RecruitmentScope $scope, array $abilities): array
    {
        $stages = $this->transitions($scope, CompanyAccess::APPLICATIONS_VIEW)
            ->join('applications', 'applications.id', '=', 'steps.application_id')
            ->join('job_listings as jobs', 'jobs.id', '=', 'applications.job_id')
            ->selectRaw("'stage' AS kind, steps.id, steps.actor_id, 'application' AS subject_type, steps.application_id AS subject_id,
                NULL AS action, jobs.title AS job, steps.to_stage AS stage, steps.public_status AS status, steps.created_at");
        $events = DB::table('recruitment_activities as activity')->where('company_id', $scope->company->id)
            ->where(fn (Builder $visible) => $this->visibleActivity($visible, $scope, $abilities))
            ->selectRaw("'event' AS kind, activity.id, activity.actor_id, activity.subject_type, activity.subject_id,
                activity.action, NULL AS job, NULL AS stage, NULL AS status, activity.created_at");
        $members = DB::table('company_members')->where('company_id', $scope->company->id)->where('active', true)->select('user_id')
            ->unionAll(DB::table('companies')->where('id', $scope->company->id)->select('user_id'));

        return DB::query()->fromSub($stages->unionAll($events), 'feed')->join('users as actors', 'actors.id', '=', 'feed.actor_id')
            ->leftJoin('job_listings as event_jobs', fn ($join) => $join
                ->on('event_jobs.id', '=', 'feed.subject_id')->where('feed.subject_type', 'job')
                ->where('event_jobs.company_id', $scope->company->id))
            ->whereIn('feed.actor_id', $members)->orderByDesc('feed.created_at')->orderByDesc('feed.id')->orderBy('feed.kind')->limit(8)
            ->select('feed.kind', 'feed.id', 'feed.subject_type', 'feed.subject_id', 'feed.action',
                'feed.stage', 'feed.status', 'feed.created_at', 'actors.name as actor')
            ->selectRaw('COALESCE(feed.job, event_jobs.title) AS job')->get()
            ->map(static fn (object $event): array => (array) $event)->all();
    }

    private function visibleActivity(Builder $visible, RecruitmentScope $scope, array $abilities): void
    {
        $applications = $scope->applications()->select('applications.id');
        $visible->where(fn (Builder $events) => $events->where('subject_type', 'application')->whereIn('subject_id', $applications)
            ->whereIn('action', in_array(CompanyAccess::NOTES_VIEW, $abilities, true)
                ? ['application.assigned', 'scorecard.saved'] : ['application.assigned']))
            ->orWhere(fn (Builder $events) => $events->where('subject_type', 'interview')
                ->whereIn('subject_id', DB::table('recruitment_interviews')->where('company_id', $scope->company->id)
                    ->whereIn('application_id', $applications)->select('id')));

        $visible->when(in_array(CompanyAccess::OFFERS_VIEW, $abilities, true), fn (Builder $query) => $query
            ->orWhere(fn (Builder $events) => $events->where('subject_type', 'offer')
                ->whereIn('subject_id', DB::table('recruitment_offers')->where('company_id', $scope->company->id)
                    ->whereIn('application_id', $scope->applications(CompanyAccess::OFFERS_VIEW)->select('applications.id'))->select('id'))))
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

    private function transitions(RecruitmentScope $scope, string $ability): Builder
    {
        return DB::table('recruitment_stage_transitions as steps')->where('steps.company_id', $scope->company->id)
            ->whereIn('steps.application_id', $scope->applications($ability)->select('applications.id'));
    }
}
