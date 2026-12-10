<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobCommand;
use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class JobManagementQuery
{
    private const PRIORITY = "COALESCE(recruitment.priority, 'normal')";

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

        $sort = $filters['sort'] ?? 'published_at';
        abort_if($sort === 'applications_count' && ! $readApplications, 403);
        $direction = $filters['direction'] ?? 'desc';
        match ($sort) {
            'title' => $jobs->orderByRaw('job_listings.title COLLATE NOCASE '.$direction),
            'expires_at' => $jobs->orderByRaw('job_listings.expires_at IS NULL')->orderBy('job_listings.expires_at', $direction),
            'views_count' => $jobs->orderBy('job_listings.views_count', $direction),
            'applications_count' => $jobs->orderBy('applications_count', $direction),
            'priority' => $jobs->orderByRaw("CASE ".self::PRIORITY." WHEN 'urgent' THEN 4 WHEN 'high' THEN 3 WHEN 'normal' THEN 2 ELSE 1 END ".$direction),
            default => $jobs->orderByRaw('COALESCE(job_listings.published_at, job_listings.created_at) '.$direction),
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
        foreach ($page->getCollection() as $job) {
            $job->forceFill([
                'saves_count' => (int) ($saves[$job->id] ?? 0),
                'hired_count' => $readApplications ? ($hires[$job->id] ?? 0) : null,
                'interviews_count' => $readApplications ? ($interviews[$job->id] ?? 0) : null,
                'offers_count' => $readOffers ? ($offers[$job->id] ?? 0) : null,
                'management_actions' => self::actions($job, $access['can_create_jobs'], $manage, $readApplications, isset($can[CompanyAccess::ANALYTICS_VIEW])),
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
            ->withCasts(['editor_salary' => 'array'])
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('job_listings.status', $filters['status']))
            ->when(isset($filters['priority']), fn (Builder $query) => $query->whereRaw(self::PRIORITY.' = ?', [$filters['priority']]))
            ->when(isset($filters['department_id']), fn (Builder $query) => $query->where('department.id', $filters['department_id']))
            ->when(isset($filters['recruiter_id']), fn (Builder $query) => $query->where('recruitment.assigned_to', $filters['recruiter_id']));

        $state = $filters['lifecycle'] ?? null;
        if ($state === 'active') {
            $jobs->where('job_listings.status', 'active')->where('job_listings.is_draft', false)
                ->whereNull('job_listings.paused_at')->whereNull('job_listings.archived_at')
                ->where(fn (Builder $expiry) => $expiry->whereNull('job_listings.expires_at')->orWhere('job_listings.expires_at', '>', now()));
        } elseif ($state !== null) {
            $jobs->lifecycle($state);
        }
        if (filled($filters['search'] ?? null)) {
            BooleanSearch::whereContainsAny($jobs, ['job_listings.title', 'job_listings.location'], [$filters['search']]);
        }

        return $jobs;
    }

    public function actionsFor(User $actor, JobListing $job): array
    {
        $company = $job->company;
        $membership = CompanyAccess::isOwner($actor, $company) ? null : CompanyAccess::membership($actor, $company);
        $access = CompanyAccess::summary($actor, $company, $membership);
        $can = array_fill_keys($access['abilities'], true);

        $actions = self::actions(
            $job, $access['can_create_jobs'], isset($can[CompanyAccess::JOBS_MANAGE]),
            isset($can[CompanyAccess::APPLICATIONS_VIEW]), isset($can[CompanyAccess::ANALYTICS_VIEW]),
        );

        return isset($can[CompanyAccess::CANDIDATES_SEARCH]) ? [...$actions, 'matches'] : $actions;
    }

    private function hires(int $company, array $ids): array
    {
        return DB::table('applications as applications')->whereIn('applications.job_id', $ids)
            ->leftJoin('recruitment_cases as cases', fn (JoinClause $join) => $join
                ->on('cases.application_id', 'applications.id')->where('cases.company_id', $company))
            ->whereNull('applications.withdrawn_at')->whereRaw("COALESCE(cases.public_status, applications.status) = 'hired'")
            ->groupBy('applications.job_id')->selectRaw('applications.job_id, count(*) as total')->pluck('total', 'job_id')->all();
    }

    private function interviews(int $company, array $ids): array
    {
        return DB::table('recruitment_interviews as interviews')
            ->join('applications', 'applications.id', '=', 'interviews.application_id')
            ->where('interviews.company_id', $company)->whereIn('applications.job_id', $ids)
            ->whereNotIn('interviews.status', ['cancelled', 'declined'])
            ->groupBy('applications.job_id')->selectRaw('applications.job_id, count(*) as total')->pluck('total', 'job_id')->all();
    }

    private function offers(int $company, array $ids): array
    {
        return DB::table('recruitment_stage_transitions as stages')
            ->join('applications', 'applications.id', '=', 'stages.application_id')
            ->where('stages.company_id', $company)->whereIn('applications.job_id', $ids)->where('stages.public_status', 'offer')
            ->groupBy('applications.job_id')->selectRaw('applications.job_id, count(distinct stages.application_id) as total')
            ->pluck('total', 'job_id')->all();
    }

    public static function actions(JobListing $job, bool $canCopy, bool $manage, bool $applications, bool $analytics): array
    {
        $state = $job->lifecycleStatus();
        $actions = ['preview'];
        if ($manage && $state !== 'archived') {
            $actions[] = 'edit';
            $actions[] = 'assign';
            foreach ([JobCommand::Publish, JobCommand::Pause, JobCommand::Extend, JobCommand::Close, JobCommand::Archive] as $command) {
                if ($command->visibleFor($state)) {
                    $actions[] = $command->value;
                }
            }
        }
        if ($manage && $canCopy) {
            $actions[] = 'copy';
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
