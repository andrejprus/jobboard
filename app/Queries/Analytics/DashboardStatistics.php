<?php

namespace App\Queries\Analytics;

use App\Enums\Analytics\DashboardPeriod;
use App\Enums\Applications\ApplicationStatus;
use App\Enums\Companies\CompanyVerificationStatus;
use App\Enums\Jobs\JobLifecycle;
use App\Filters\Geography\LocationFilters;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\CandidateProfiles\Profile;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\Moderation\Report;
use App\Models\Resumes\Resume;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

final class DashboardStatistics
{
    public function read(array $filters, array $location): array
    {
        $now = now();
        $period = isset($filters['period']) ? DashboardPeriod::from($filters['period']) : DashboardPeriod::All;
        $start = $this->start($period, $now);
        $hasCanonicalLocation = isset($filters['country_code']) || isset($filters['region_id']) || isset($filters['city_id']);
        $hasLocation = $hasCanonicalLocation || isset($filters['country']) || isset($filters['city']);
        $jobs = $hasCanonicalLocation ? LocationFilters::jobsAt(JobListing::query(), $location) : JobListing::query();
        $companies = Company::query();
        $users = User::query();
        $profilesAvailable = Schema::hasTable((new Profile)->getTable());

        foreach (['company' => 'company_id', 'category' => 'category_id', 'country' => 'country', 'city' => 'city'] as $filter => $column) {
            if (isset($filters[$filter])) {
                $jobs->where($column, $filters[$filter]);
            }
        }

        $jobIds = (clone $jobs)->select($jobs->getModel()->getQualifiedKeyName());
        $applications = Application::query()->whereIn('job_id', $jobIds);
        $companies->when(isset($filters['company']), fn (Builder $query) => $query->whereKey($filters['company']))
            ->when(isset($filters['category']) || $hasLocation, fn (Builder $query) => $query
                ->whereIn($query->getModel()->getQualifiedKeyName(), (clone $jobs)->select($jobs->getModel()->qualifyColumn('company_id'))));

        if (isset($filters['company']) || isset($filters['category'])) {
            $users->where(fn (Builder $query) => $query
                ->whereIn($query->getModel()->getQualifiedKeyName(), (clone $companies)->select('user_id'))
                ->orWhereIn($query->getModel()->getQualifiedKeyName(), (clone $applications)->select('user_id')));
        }

        if ($profilesAvailable) {
            if ($hasCanonicalLocation) {
                LocationFilters::candidates($users, $location);
            }
            $dimensions = array_intersect_key($filters, array_flip(['country', 'city', 'locale']));
            if ($dimensions !== []) {
                $users->whereHas('careerProfile', function (Builder $profile) use ($dimensions): void {
                    foreach ($dimensions as $dimension => $value) {
                        $profile->where("data->{$dimension}", $value);
                    }
                });
            }
        } elseif ($hasLocation || isset($filters['locale'])) {
            $users->whereKey([]);
        }

        $reports = Report::query()->open();
        if ($hasLocation || isset($filters['company']) || isset($filters['category']) || isset($filters['locale'])) {
            $subjects = [
                JobListing::class => $jobIds,
                Company::class => (clone $companies)->select($companies->getModel()->getQualifiedKeyName()),
                User::class => (clone $users)->select($users->getModel()->getQualifiedKeyName()),
            ];
            $reports->whereHasMorph('reportable', array_keys($subjects), fn (Builder $query, string $model) => $query->whereIn(
                $query->getModel()->getQualifiedKeyName(), $subjects[$model],
            ));
        }

        if ($start !== null) {
            foreach ([$users, $companies, $jobs, $applications, $reports] as $query) {
                $query->where($query->getModel()->qualifyColumn('created_at'), '>=', $start);
            }
        }

        $totalHires = (clone $applications)->where(fn (Builder $query) => $query
            ->where('status', ApplicationStatus::Hired)
            ->when(Schema::hasTable((new RecruitmentStageTransition)->getTable()), fn (Builder $history) => $history
                ->orWhereHas('stageTransitions', fn (Builder $transition) => $transition
                    ->where('public_status', ApplicationStatus::Hired)
                    ->when($start, fn (Builder $period) => $period->where('created_at', '>=', $start)))))->count();
        $filteredJobs = fn (Builder $query): Builder => $query->whereIn($query->getModel()->getQualifiedKeyName(),
            (clone $jobs)->select($jobs->getModel()->getQualifiedKeyName()));

        return [
            'metrics' => [
                'users' => (clone $users)->count(),
                'candidates' => (clone $users)->candidates()->count(),
                'employers' => (clone $users)->employers()->count(),
                'users_active' => (clone $users)->whereNull('blocked_at')->count(),
                'users_blocked' => (clone $users)->whereNotNull('blocked_at')->count(),
                'companies' => (clone $companies)->count(),
                'companies_pending' => $companies->whereNull('verified_at')
                    ->whereDoesntHave('adminReview', fn (Builder $query) => $query
                        ->whereNotIn('status', [CompanyVerificationStatus::Pending, CompanyVerificationStatus::DocumentsRequested]))->count(),
                ...$this->jobTotals($jobs),
                'applications' => (clone $applications)->count(),
                'submitted_resumes' => $applications->whereNotNull('resume_path')->count(),
                'managed_resumes' => Schema::hasTable((new Resume)->getTable())
                    ? Resume::query()->whereIn('user_id', (clone $users)->select($users->getModel()->getQualifiedKeyName()))
                        ->when($start, fn (Builder $query) => $query->where('created_at', '>=', $start))->count()
                    : null,
                'hires' => $totalHires,
                'reports_open' => $reports->count(),
            ],
            ...$this->registrations(clone $users, $now),
            'occupations' => $this->groupsByReference(Category::query()->whereHas('jobsInSameNamedCategories', $filteredJobs), 'jobsInSameNamedCategories', $filteredJobs),
            'skills' => $this->groupsByReference(Skill::query()->whereHas('jobs', $filteredJobs), 'jobs', $filteredJobs),
            'countries' => $this->groupsByPlace(clone $jobs, 'country', 'jobsInSameCountry', $filteredJobs),
            'cities' => $this->groupsByPlace(clone $jobs, 'city', 'jobsInSameCity', $filteredJobs),
            'languages' => $profilesAvailable ? $this->groupsByLanguage($users) : [],
        ];
    }

    /** @param Builder<User> $users */
    private function registrations(Builder $users, Carbon $now): array
    {
        $periods = [DashboardPeriod::Today, DashboardPeriod::Week, DashboardPeriod::Month, DashboardPeriod::Year];
        $boundaries = [];
        foreach ($periods as $period) {
            $boundaries[$period->value] = $this->start($period, $now);
        }
        $registrations = array_fill_keys(array_keys($boundaries), 0);
        $trend = [];
        $cursor = $now->copy()->startOfMonth()->subMonths(5);
        $start = min($cursor->copy(), $boundaries[DashboardPeriod::Year->value]);
        for ($offset = 0; $offset < 6; $offset++) {
            $trend[$cursor->format('Y-m')] = ['label' => $cursor->toDateString(), 'value' => 0];
            $cursor->addMonth();
        }

        foreach ($users->where('created_at', '>=', $start)->select('id', 'created_at')->lazyById(1000) as $user) {
            foreach ($boundaries as $period => $boundary) {
                $registrations[$period] += (int) ($user->created_at >= $boundary);
            }
            $month = $user->created_at->format('Y-m');
            if (isset($trend[$month])) {
                $trend[$month]['value']++;
            }
        }

        return ['registrations' => $registrations, 'registration_trend' => array_values($trend)];
    }

    /** @param Builder<JobListing> $jobs */
    private function jobTotals(Builder $jobs): array
    {
        $closed = (clone $jobs)->whereNotNull('closed_at')->where(fn (Builder $period) => $period
            ->whereColumn('closed_at', '>=', 'published_at')
            ->orWhere(fn (Builder $unpublished) => $unpublished->whereNull('published_at')->whereColumn('closed_at', '>=', 'created_at')));
        $seconds = $samples = 0;
        foreach ($closed->select(['id', 'created_at', 'published_at', 'closed_at'])->lazyById(1000) as $job) {
            $closedAt = CarbonImmutable::parse($job->getRawOriginal('closed_at'));
            $startedAt = CarbonImmutable::parse($job->getRawOriginal('published_at') ?? $job->getRawOriginal('created_at'));
            $seconds += $closedAt->getTimestamp() - $startedAt->getTimestamp();
            $samples++;
        }

        return [
            'jobs_active' => (clone $jobs)->available()->count(),
            'jobs_closed' => (clone $jobs)->lifecycle(JobLifecycle::Closed)->count(),
            'jobs_expired' => (clone $jobs)->lifecycle(JobLifecycle::Expired, requireApproval: false)->count(),
            'jobs_archived' => (clone $jobs)->lifecycle(JobLifecycle::Archived)->count(),
            'jobs_draft' => (clone $jobs)->lifecycle(JobLifecycle::Draft)->count(),
            'jobs_paused' => (clone $jobs)->lifecycle(JobLifecycle::Paused)->count(),
            'average_days_to_close' => $samples === 0 ? null : round($seconds / $samples / 86400, 1),
        ];
    }

    private function start(DashboardPeriod $period, Carbon $now): ?Carbon
    {
        return match ($period) {
            DashboardPeriod::Today => $now->copy()->startOfDay(),
            DashboardPeriod::Week => $now->copy()->startOfWeek(),
            DashboardPeriod::Month => $now->copy()->startOfMonth(),
            DashboardPeriod::Year => $now->copy()->startOfYear(),
            DashboardPeriod::All => null,
        };
    }

    /**
     * @template TModel of Category|Skill
     *
     * @param  Builder<TModel>  $references
     * @param  \Closure(Builder<JobListing>): Builder<JobListing>  $filteredJobs
     */
    private function groupsByReference(Builder $references, string $relation, \Closure $filteredJobs): array
    {
        return $references->select('name as label')->distinct()->where('name', '<>', '')
            ->withCount([$relation.' as value' => $filteredJobs])
            ->orderByDesc('value')->orderBy('label')->limit(8)->get()
            ->map(static fn (Model $row): array => ['label' => $row->getAttribute('label'), 'value' => (int) $row->getAttribute('value')])->all();
    }

    /**
     * @param  Builder<JobListing>  $jobs
     * @param  \Closure(Builder<JobListing>): Builder<JobListing>  $filteredJobs
     */
    private function groupsByPlace(Builder $jobs, string $field, string $relation, \Closure $filteredJobs): array
    {
        $outerKey = $jobs->getModel()->getQualifiedKeyName();

        return $jobs->whereNotNull($field)->where($field, '<>', '')->select($field.' as label')
            ->whereDoesntHave($relation, fn (Builder $related) => $filteredJobs($related)
                ->whereColumn($related->getModel()->getQualifiedKeyName(), '<', $outerKey))
            ->withCount([$relation.' as value' => $filteredJobs])
            ->orderByDesc('value')->orderBy('label')->limit(8)->get()
            ->map(static fn (JobListing $row): array => ['label' => $row->getAttribute('label'), 'value' => (int) $row->getAttribute('value')])->all();
    }

    /** @param Builder<User> $users */
    private function groupsByLanguage(Builder $users): array
    {
        $counts = [];
        $profiles = Profile::query()->whereIn('user_id', (clone $users)->select($users->getModel()->getQualifiedKeyName()))
            ->whereNotNull('data->locale')->where('data->locale', '<>', '')->select('id', 'data->locale as locale_code');

        foreach ($profiles->lazyById(1000) as $profile) {
            $locale = $profile->getAttribute('locale_code');
            $counts[$locale] = ($counts[$locale] ?? 0) + 1;
        }

        return $this->topGroups($counts);
    }

    /** @param array<string|int, int> $counts */
    private function topGroups(array $counts): array
    {
        ksort($counts, SORT_STRING);
        arsort($counts);

        $groups = [];
        foreach (array_slice($counts, 0, 8, preserve_keys: true) as $label => $value) {
            $groups[] = ['label' => (string) $label, 'value' => $value];
        }

        return $groups;
    }
}
