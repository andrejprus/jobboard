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
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Jobs\JobPublication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\LengthAwarePaginator;

final class JobManagementQuery
{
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
            JobManagementSort::Title => $jobs->orderBy('title_sort_key', $direction->value),
            JobManagementSort::ExpiresAt => $jobs->withExists(['ownListing as has_expiry' => fn (Builder $listing) => $listing->whereNotNull('expires_at')])
                ->orderByDesc('has_expiry')->orderBy('expires_at', $direction->value),
            JobManagementSort::ViewsCount => $jobs->orderBy('views_count', $direction->value),
            JobManagementSort::ApplicationsCount => $jobs->orderBy('applications_count', $direction->value),
            JobManagementSort::Priority => $this->orderByPriority($jobs, $direction),
            JobManagementSort::PublishedAt => $jobs->orderByPublication($direction->value),
        };
        $page = $jobs->orderByDesc('id')->paginate((int) ($filters['per_page'] ?? 15), page: (int) ($filters['page'] ?? 1));
        $rows = $page->getCollection();
        if ($rows->isEmpty()) {
            return $page;
        }

        $counts = ['favorites as saves_count'];
        if ($readApplications) {
            $counts['applications as hired_count'] = fn (Builder|Relation $applications) => $applications->whereNull('withdrawn_at')
                ->where(fn (Builder $status) => $status
                    ->whereRelation('recruitmentCase', 'public_status', ApplicationStatus::Hired)
                    ->orWhere(fn (Builder $legacy) => $legacy->whereDoesntHave('recruitmentCase')
                        ->where('status', ApplicationStatus::Hired)));
            $counts['interviews'] = fn (Builder|Relation $interviews) => $interviews
                ->where($interviews->getModel()->qualifyColumn('company_id'), $company->id)
                ->whereNotIn($interviews->getModel()->qualifyColumn('status'), [InterviewStatus::Cancelled, InterviewStatus::Declined]);
        }
        if ($readOffers) {
            $counts['applications as offers_count'] = fn (Builder|Relation $applications) => $applications->whereHas(
                'stageTransitions', fn (Builder $history) => $history->where('company_id', $company->id)
                    ->where('public_status', ApplicationStatus::Offer),
            );
        }
        $rows->loadCount($counts);

        $canPublish = $manage && $page->getCollection()->contains(fn (JobListing $job) => JobCommand::Publish->visibleFor($job->lifecycleStatus()))
            && JobPublication::canPublishAnother($company);
        foreach ($rows as $job) {
            $recruitment = $job->recruitmentDetail;
            $form = $job->jobFormDetails;
            $department = $form?->editorDepartment;
            $recruiter = $recruitment?->recruiter;
            $job->forceFill([
                'priority' => $recruitment->priority ?? JobPriority::Normal,
                'openings' => $recruitment->openings ?? 1,
                'department_id' => $department?->id, 'department_name' => $department?->name,
                'recruiter_id' => $recruiter?->id, 'recruiter_name' => $recruiter?->name,
                'editor_salary' => $form?->editor_salary,
                'management_actions' => self::actions($job, $access['can_create_jobs'], $manage, $readApplications,
                    isset($can[CompanyAccess::ANALYTICS_VIEW]), $canPublish),
            ]);
        }

        return $page;
    }

    /** @return Builder<JobListing> */
    private function selection(User $actor, Company $company, array $filters): Builder
    {
        $team = CompanyMember::query()->where('company_id', $company->id)->select('user_id');
        $jobs = JobListing::query()->where('company_id', $company->id)
            ->when(CompanyAccess::isAssignedOnly($actor, $company), fn (Builder $query) => $query
                ->whereIn('id', CompanyAccess::assignedJobIds($actor, $company)))
            ->select([
                'id', 'company_id', 'title', 'status', 'moderation_status', 'is_draft', 'archived_at',
                'paused_at', 'created_at', 'published_at', 'expires_at', 'location', 'salary_range',
                'currency', 'views_count',
            ])
            ->with([
                'recruitmentDetail:job_id,company_id,assigned_to,priority,openings',
                'recruitmentDetail.recruiter' => fn ($recruiters) => $recruiters->select('id', 'name')->where(
                    fn (Builder $eligible) => $eligible->whereKey($company->user_id)->orWhereIn('id', $team),
                ),
                'jobFormDetails' => fn ($form) => $form->select('job_id', 'data->department_id as editor_department_id', 'data->salary as editor_salary')
                    ->withCasts(['editor_salary' => 'array']),
                'jobFormDetails.editorDepartment' => fn ($departments) => $departments->select('id', 'name')->where('company_id', $company->id),
            ])
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', JobStatus::from($filters['status'])))
            ->when(isset($filters['priority']), function (Builder $query) use ($filters): void {
                $priority = JobPriority::from($filters['priority']);
                $query->where(fn (Builder $matches) => $matches->whereRelation('recruitmentDetail', 'priority', $priority)
                    ->when($priority === JobPriority::Normal, fn (Builder $normal) => $normal->orWhereDoesntHave('recruitmentDetail')));
            })
            ->when(isset($filters['department_id']), fn (Builder $query) => $query->whereHas('jobFormDetails', fn (Builder $form) => $form
                ->whereIn('data->department_id', JobFormDepartment::query()->where('company_id', $company->id)
                    ->whereKey($filters['department_id'])->select('id'))))
            ->when(isset($filters['recruiter_id']), fn (Builder $query) => $query
                ->whereRelation('recruitmentDetail', 'assigned_to', $filters['recruiter_id']));

        if (isset($filters['lifecycle'])) {
            $jobs->lifecycle(JobLifecycle::from($filters['lifecycle']), requireApproval: false);
        }
        if (filled($filters['search'] ?? null)) {
            BooleanSearch::whereContainsAny($jobs, ['title', 'location'], [$filters['search']]);
        }

        return $jobs;
    }

    /** @param Builder<JobListing> $jobs */
    private function orderByPriority(Builder $jobs, SortDirection $direction): void
    {
        $jobs->withExists([
            'recruitmentDetail as urgent_priority' => fn (Builder $detail) => $detail->where('priority', JobPriority::Urgent),
            'recruitmentDetail as high_priority' => fn (Builder $detail) => $detail->where('priority', JobPriority::High),
            'recruitmentDetail as non_normal_priority' => fn (Builder $detail) => $detail->where('priority', '<>', JobPriority::Normal),
        ])->orderBy('urgent_priority', $direction->value)->orderBy('high_priority', $direction->value)
            ->orderBy('non_normal_priority', $direction === SortDirection::Asc ? 'desc' : 'asc');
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
