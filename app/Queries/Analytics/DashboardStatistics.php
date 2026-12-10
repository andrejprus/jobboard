<?php

namespace App\Queries\Analytics;

use App\Enums\Analytics\DashboardPeriod;
use App\Enums\Applications\ApplicationStatus;
use App\Enums\Companies\CompanyVerificationStatus;
use App\Enums\Moderation\ReportStatus;
use App\Filters\Geography\LocationFilters;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
        $jobs = $hasCanonicalLocation ? LocationFilters::jobsAt(JobListing::query(), $location)->toBase() : DB::table('job_listings');
        $companies = DB::table('companies');
        $users = DB::table('users');
        $profilesAvailable = Schema::hasTable('candidate_profiles');

        foreach (['company' => 'company_id', 'category' => 'category_id', 'country' => 'country', 'city' => 'city'] as $filter => $column) {
            if (isset($filters[$filter])) {
                $jobs->where("job_listings.{$column}", $filters[$filter]);
            }
        }

        $jobIds = (clone $jobs)->select('job_listings.id');
        $applications = DB::table('applications')->whereIn('job_id', clone $jobIds);
        $companies->when(isset($filters['company']), fn (Builder $q) => $q->where('companies.id', $filters['company']))
            ->when(isset($filters['category']) || $hasLocation, fn (Builder $q) => $q->whereIn('companies.id', (clone $jobs)->select('company_id')));

        if (isset($filters['company']) || isset($filters['category'])) {
            $users->where(fn (Builder $q) => $q
                ->whereIn('users.id', (clone $companies)->select('user_id'))
                ->orWhereIn('users.id', (clone $applications)->select('user_id')));
        }

        if ($profilesAvailable) {
            $users->leftJoin('candidate_profiles', 'candidate_profiles.user_id', '=', 'users.id');
            if ($hasCanonicalLocation) {
                $users->whereIn('users.id', LocationFilters::candidates(User::query(), $location)->select('users.id'));
            }
            foreach (['country', 'city', 'locale'] as $dimension) {
                if (isset($filters[$dimension])) {
                    $users->where("candidate_profiles.data->{$dimension}", $filters[$dimension]);
                }
            }
        } elseif ($hasLocation || isset($filters['locale'])) {
            $users->whereRaw('1 = 0');
        }

        $reports = DB::table('reports');
        if ($hasLocation || count(array_intersect_key($filters, array_flip(['company', 'category', 'locale']))) > 0) {
            $reports->where(fn (Builder $q) => $q
                ->where(fn (Builder $r) => $r->where('reportable_type', (new JobListing)->getMorphClass())->whereIn('reportable_id', clone $jobIds))
                ->orWhere(fn (Builder $r) => $r->where('reportable_type', (new Company)->getMorphClass())->whereIn('reportable_id', (clone $companies)->select('companies.id')))
                ->orWhere(fn (Builder $r) => $r->where('reportable_type', (new User)->getMorphClass())->whereIn('reportable_id', (clone $users)->select('users.id'))));
        }

        if ($start !== null) {
            $users->where('users.created_at', '>=', $start);
            $companies->where('companies.created_at', '>=', $start);
            $jobs->where('job_listings.created_at', '>=', $start);
            $applications->where('applications.created_at', '>=', $start);
            $reports->where('reports.created_at', '>=', $start);
        }

        [$accounts, $registrations] = $this->accountTotals($users, $now);

        $months = [];
        $cursor = $now->copy()->startOfMonth()->subMonths(5);
        $monthlyCounts = (clone $users)->where('users.created_at', '>=', $cursor)
            ->selectRaw("strftime('%Y-%m', users.created_at) AS bucket, COUNT(*) AS total")
            ->groupBy('bucket')->pluck('total', 'bucket');

        for ($i = 0; $i < 6; $i++) {
            $months[] = ['label' => $cursor->toDateString(), 'value' => (int) ($monthlyCounts[$cursor->format('Y-m')] ?? 0)];
            $cursor->addMonth();
        }

        $jobTotals = $this->jobTotals($jobs, $now);
        $submitted = (clone $applications)->whereNotNull('resume_path')->count();

        $hireIds = Schema::hasTable('recruitment_stage_transitions')
            ? DB::table('recruitment_stage_transitions')->where('public_status', ApplicationStatus::Hired)
                ->when($start, fn (Builder $q) => $q->where('created_at', '>=', $start))
                ->select('application_id')
            : null;

        $totalHires = (clone $applications)->where(fn (Builder $q) => $q
            ->where('status', ApplicationStatus::Hired)
            ->when($hireIds, fn (Builder $withRecordedHires) => $withRecordedHires->orWhereIn('applications.id', $hireIds)))->count();

        return [
            'metrics' => [
                ...$accounts,
                'companies' => (clone $companies)->count(),
                'companies_pending' => (clone $companies)->leftJoin('company_admin_reviews', 'company_admin_reviews.company_id', '=', 'companies.id')
                    ->whereNull('verified_at')
                    ->where(fn (Builder $q) => $q->whereNull('company_admin_reviews.status')->orWhereIn('company_admin_reviews.status', [CompanyVerificationStatus::Pending, CompanyVerificationStatus::DocumentsRequested]))->count(),
                ...$jobTotals,
                'applications' => (clone $applications)->count(),
                'submitted_resumes' => $submitted,
                'managed_resumes' => Schema::hasTable('candidate_resumes')
                    ? DB::table('candidate_resumes')->whereNull('deleted_at')->whereIn('user_id', (clone $users)->select('users.id'))
                        ->when($start, fn (Builder $q) => $q->where('created_at', '>=', $start))->count()
                    : null,
                'hires' => $totalHires,
                'reports_open' => $reports->where('status', ReportStatus::Open)->count(),
            ],
            'registrations' => $registrations,
            'registration_trend' => $months,
            'occupations' => $this->group((clone $jobs)->join('categories', 'categories.id', '=', 'job_listings.category_id'), 'categories.name'),
            'skills' => $this->group((clone $jobs)->join('job_skill', 'job_skill.job_listing_id', '=', 'job_listings.id')->join('skills', 'skills.id', '=', 'job_skill.skill_id'), 'skills.name'),
            'countries' => $this->group(clone $jobs, 'job_listings.country'),
            'cities' => $this->group(clone $jobs, 'job_listings.city'),
            'languages' => $profilesAvailable ? $this->group(clone $users, "json_extract(candidate_profiles.data, '$.locale')") : [],
        ];
    }

    private function accountTotals(Builder $users, Carbon $now): array
    {
        $summary = (clone $users)->selectRaw("
            COUNT(*) AS users,
            COUNT(CASE WHEN COALESCE(users.is_admin, 0) = 0 AND users.role = 'seeker' THEN 1 END) AS candidates,
            COUNT(CASE WHEN COALESCE(users.is_admin, 0) = 0 AND users.role = 'employer' THEN 1 END) AS employers,
            COUNT(CASE WHEN users.blocked_at IS NULL THEN 1 END) AS users_active,
            COUNT(users.blocked_at) AS users_blocked
        ");
        $periods = [DashboardPeriod::Today, DashboardPeriod::Week, DashboardPeriod::Month, DashboardPeriod::Year];
        foreach ($periods as $period) {
            $summary->selectRaw("COUNT(CASE WHEN users.created_at >= ? THEN 1 END) AS {$period->value}", [$this->start($period, $now)]);
        }

        $totals = array_map('intval', (array) $summary->first());
        $registrations = array_intersect_key($totals, array_flip(array_column($periods, 'value')));

        return [array_diff_key($totals, $registrations), $registrations];
    }

    private function jobTotals(Builder $jobs, Carbon $now): array
    {
        $normal = 'archived_at IS NULL AND paused_at IS NULL AND is_draft = 0';
        $active = "{$normal} AND status = 'active'";
        $totals = (clone $jobs)->selectRaw("
            COUNT(CASE WHEN {$active} AND moderation_status = 'approved' AND (expires_at IS NULL OR expires_at > ?) THEN 1 END) AS jobs_active,
            COUNT(CASE WHEN {$normal} AND status = 'closed' THEN 1 END) AS jobs_closed,
            COUNT(CASE WHEN {$active} AND expires_at <= ? THEN 1 END) AS jobs_expired,
            COUNT(archived_at) AS jobs_archived,
            COUNT(CASE WHEN archived_at IS NULL AND is_draft = 1 THEN 1 END) AS jobs_draft,
            COUNT(CASE WHEN archived_at IS NULL AND is_draft = 0 AND paused_at IS NOT NULL THEN 1 END) AS jobs_paused,
            AVG(CASE WHEN closed_at >= COALESCE(published_at, created_at)
                THEN julianday(closed_at) - julianday(COALESCE(published_at, created_at)) END) AS average_days
        ", [$now, $now])->first();
        $data = (array) $totals;
        unset($data['average_days']);

        return [
            ...array_map('intval', $data),
            'average_days_to_close' => $totals->average_days === null ? null : round((float) $totals->average_days, 1),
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

    private function group(Builder $query, string $field): array
    {
        return $query->whereRaw("{$field} IS NOT NULL AND {$field} <> ''")
            ->selectRaw("{$field} AS label, COUNT(*) AS value")->groupByRaw($field)
            ->orderByDesc('value')->orderBy('label')->limit(8)->get()->all();
    }
}
