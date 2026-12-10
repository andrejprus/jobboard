<?php

namespace App\Queries\Jobs;

use App\Enums\Applications\ApplicationStatus;
use App\Enums\Interviews\InterviewStatus;
use App\Enums\Jobs\JobCommand;
use App\Enums\Jobs\JobLifecycle;
use App\Enums\Jobs\JobManagementSort;
use App\Enums\Jobs\JobPriority;
use App\Enums\Jobs\JobStatus;
use App\Enums\System\SortDirection;
use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Jobs\JobPublication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class JobManagementQuery
{
    private const PRIORITY = "COALESCE(recruitment.priority, '".JobPriority::Normal->value."')";

    /** @return LengthAwarePaginator<int, JobListing> */
    public function page(User $actor, Company $company, array $filters): LengthAwarePaginator
    {
        $membership = CompanyAccess::isOwner($actor, $company) ? null : CompanyAccess::membership($actor, $company);
        $access = CompanyAccess::summary($actor, $company, $membership);
        $can = array_fill_keys($access['abilities'], true);
        $readApplications = isset($can[CompanyAccess::APPLICATIONS_VIEW]);
        $readOffers = isset($can[CompanyAccess::OFFERS_VIEW]);
        $manage = isset($can[CompanyAccess::JOBS_MANAGE]);
        $jobs = $this->selection($actor, $company, $filters);
        if ($readApplications) {
            $jobs->withCount('applications');
        }

        $sort = isset($filters['sort']) ? JobManagementSort::from($filters['sort']) : JobManagementSort::PublishedAt;
        abort_if($sort === JobManagementSort::ApplicationsCount && ! $readApplications, 403);
        $direction = isset($filters['direction']) ? SortDirection::from($filters['direction']) : SortDirection::Desc;
        match ($sort) {
            JobManagementSort::Title => $jobs->orderByRaw('job_listings.title COLLATE NOCASE '.$direction->value),
            JobManagementSort::ExpiresAt => $jobs->orderByRaw('job_listings.expires_at IS NULL')->orderBy('job_listings.expires_at', $direction->value),
            JobManagementSort::ViewsCount => $jobs->orderBy('job_listings.views_count', $direction->value),
            JobManagementSort::ApplicationsCount => $jobs->orderBy('applications_count', $direction->value),
            JobManagementSort::Priority => $this->orderByPriority($jobs, $direction),
            JobManagementSort::PublishedAt => $jobs->orderByRaw('COALESCE(job_listings.published_at, job_listings.created_at) '.$direction->value),
        };
        $page = $jobs->orderByDesc('job_listings.id')->paginate((int) ($filters['per_page'] ?? 15), page: (int) ($filters['page'] ?? 1));
        $ids = $page->getCollection()->modelKeys();
        if ($ids === []) {
            return $page;
        }

        $saves = DB::table('candidate_favorites')->whereIn('job_id', $ids)->groupBy('job_id')
            ->selectRaw('job_id, count(*) as total')->pluck('total', 'job_id');
        $hires = $readApplications ? $this->hires($company->id, $ids) : [];
        $interviews = $readApplications ? $this->interviews($company->id, $ids) : [];
        $offers = $readOffers ? $this->offers($company->id, $ids) : [];
        $canPublish = $manage && $page->getCollection()->contains(fn (JobListing $job) => JobCommand::Publish->visibleFor($job->lifecycleStatus()))
            && JobPublication::canPublishAnother($company);
        foreach ($page->getCollection() as $job) {
            $job->forceFill([
                'saves_count' => (int) ($saves[$job->id] ?? 0),
                'hired_count' => $readApplications ? ($hires[$job->id] ?? 0) : null,
                'interviews_count' => $readApplications ? ($interviews[$job->id] ?? 0) : null,
                'offers_count' => $readOffers ? ($offers[$job->id] ?? 0) : null,
                'management_actions' => self::actions($job, $access['can_create_jobs'], $manage, $readApplications,
                    isset($can[CompanyAccess::ANALYTICS_VIEW]), $canPublish),
            ]);
        }

        return $page;
    }

    /** @return Builder<JobListing> */
    private function selection(User $actor, Company $company, array $filters): Builder
    {
        $jobs = JobListing::query()->where('job_listings.company_id', $company->id)
            ->when(CompanyAccess::isAssignedOnly($actor, $company), fn (Builder $query) => $query
                ->whereIn('job_listings.id', CompanyAccess::assignedJobIds($actor, $company)))
            ->leftJoin('recruitment_job_details as recruitment', function (JoinClause $join): void {
                $join->on('recruitment.job_id', 'job_listings.id')->on('recruitment.company_id', 'job_listings.company_id');
            })
            ->leftJoin('job_form_details as form', 'form.job_id', '=', 'job_listings.id')
            ->leftJoin('job_form_departments as department', function (JoinClause $join): void {
                $join->on('department.company_id', 'job_listings.company_id')->whereRaw("department.id = json_extract(form.data, '$.department_id')");
            })
            ->leftJoin('users as recruiter', function (JoinClause $join) use ($company): void {
                $join->on('recruiter.id', 'recruitment.assigned_to')
                    ->where(fn (JoinClause $team) => $team->where('recruiter.id', $company->user_id)
                        ->orWhereExists(DB::table('company_members')->selectRaw('1')
                            ->whereColumn('company_members.user_id', 'recruiter.id')
                            ->where('company_members.company_id', $company->id)));
            })
            ->select([
                'job_listings.id', 'job_listings.title', 'job_listings.status', 'job_listings.moderation_status',
                'job_listings.is_draft', 'job_listings.archived_at', 'job_listings.paused_at',
                'job_listings.created_at', 'job_listings.published_at', 'job_listings.expires_at', 'job_listings.location',
                'job_listings.salary_range', 'job_listings.currency', 'job_listings.views_count',
                'department.id as department_id', 'department.name as department_name',
                'recruiter.id as recruiter_id', 'recruiter.name as recruiter_name',
            ])->selectRaw(self::PRIORITY.' as priority')
            ->selectRaw('COALESCE(recruitment.openings, 1) as openings')
            ->selectRaw("json_extract(form.data, '$.salary') as editor_salary")
            ->withCasts(['editor_salary' => 'array', 'priority' => JobPriority::class])
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('job_listings.status', JobStatus::from($filters['status'])))
            ->when(isset($filters['priority']), fn (Builder $query) => $query->whereRaw(self::PRIORITY.' = ?', [JobPriority::from($filters['priority'])->value]))
            ->when(isset($filters['department_id']), fn (Builder $query) => $query->where('department.id', $filters['department_id']))
            ->when(isset($filters['recruiter_id']), fn (Builder $query) => $query->where('recruitment.assigned_to', $filters['recruiter_id']));

        if (isset($filters['lifecycle'])) {
            $jobs->lifecycle(JobLifecycle::from($filters['lifecycle']), requireApproval: false);
        }
        if (filled($filters['search'] ?? null)) {
            BooleanSearch::whereContainsAny($jobs, ['job_listings.title', 'job_listings.location'], [$filters['search']]);
        }

        return $jobs;
    }

    private function orderByPriority(Builder $jobs, SortDirection $direction): void
    {
        $priorities = JobPriority::cases();
        $order = 'CASE '.self::PRIORITY.' '.str_repeat('WHEN ? THEN ? ', count($priorities)).'ELSE ? END '.$direction->value;
        $bindings = [];
        foreach ($priorities as $priority) {
            array_push($bindings, $priority->value, $priority->rank());
        }
        $jobs->orderByRaw($order, [...$bindings, JobPriority::Low->rank()]);
    }

    public function actionsFor(User $actor, JobListing $job): array
    {
        $company = $job->company;
        $membership = CompanyAccess::isOwner($actor, $company) ? null : CompanyAccess::membership($actor, $company);
        $access = CompanyAccess::summary($actor, $company, $membership);
        $can = array_fill_keys($access['abilities'], true);

        $manage = isset($can[CompanyAccess::JOBS_MANAGE]);
        $actions = self::actions(
            $job, $access['can_create_jobs'], $manage,
            isset($can[CompanyAccess::APPLICATIONS_VIEW]), isset($can[CompanyAccess::ANALYTICS_VIEW]),
            $manage && JobCommand::Publish->visibleFor($job->lifecycleStatus()) && JobPublication::canPublishAnother($company),
        );

        return isset($can[CompanyAccess::CANDIDATES_SEARCH]) ? [...$actions, 'matches'] : $actions;
    }

    private function hires(int $company, array $ids): array
    {
        return DB::table('applications as applications')->whereIn('applications.job_id', $ids)
            ->leftJoin('recruitment_cases as cases', fn (JoinClause $join) => $join
                ->on('cases.application_id', 'applications.id')->where('cases.company_id', $company))
            ->whereNull('applications.withdrawn_at')->whereRaw('COALESCE(cases.public_status, applications.status) = ?', [ApplicationStatus::Hired->value])
            ->groupBy('applications.job_id')->selectRaw('applications.job_id, count(*) as total')->pluck('total', 'job_id')->all();
    }

    private function interviews(int $company, array $ids): array
    {
        return DB::table('recruitment_interviews as interviews')
            ->join('applications', 'applications.id', '=', 'interviews.application_id')
            ->where('interviews.company_id', $company)->whereIn('applications.job_id', $ids)
            ->whereNotIn('interviews.status', [InterviewStatus::Cancelled, InterviewStatus::Declined])
            ->groupBy('applications.job_id')->selectRaw('applications.job_id, count(*) as total')->pluck('total', 'job_id')->all();
    }

    private function offers(int $company, array $ids): array
    {
        return DB::table('recruitment_stage_transitions as stages')
            ->join('applications', 'applications.id', '=', 'stages.application_id')
            ->where('stages.company_id', $company)->whereIn('applications.job_id', $ids)->where('stages.public_status', ApplicationStatus::Offer)
            ->groupBy('applications.job_id')->selectRaw('applications.job_id, count(distinct stages.application_id) as total')
            ->pluck('total', 'job_id')->all();
    }

    private static function actions(JobListing $job, bool $canCopy, bool $manage, bool $applications, bool $analytics, bool $publish): array
    {
        $state = $job->lifecycleStatus();
        $actions = ['preview'];
        if ($manage && ! $state->isTerminal()) {
            $actions[] = 'edit';
            $actions[] = 'assign';
            foreach ([JobCommand::Publish, JobCommand::Pause, JobCommand::Extend, JobCommand::Close, JobCommand::Archive] as $command) {
                if ($command->visibleFor($state) && ($command !== JobCommand::Publish || $publish)) {
                    $actions[] = $command->value;
                }
            }
        }
        if ($manage && $canCopy) {
            $actions[] = JobCommand::Copy->value;
        }
        if ($applications) {
            $actions[] = 'applications';
        }
        if ($analytics) {
            $actions[] = 'statistics';
        }

        return $actions;
    }
}
