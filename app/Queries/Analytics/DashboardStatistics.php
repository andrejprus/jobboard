<?php

namespace App\Queries\Analytics;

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
        $start = $this->start($filters['period'] ?? 'all', $now);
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

        $byCabinet = (clone $users)->selectRaw("CASE WHEN users.is_admin THEN 'admin' ELSE users.role END AS role, COUNT(*) AS total")
            ->groupByRaw('1')->pluck('total', 'role');
        $registrations = [];

        foreach (['today', 'week', 'month', 'year'] as $period) {
            $registrations[$period] = (clone $users)->where('users.created_at', '>=', $this->start($period, $now))->count();
        }

        $months = [];
        $cursor = $now->copy()->startOfMonth()->subMonths(5);
        $monthlyCounts = (clone $users)->where('users.created_at', '>=', $cursor)
            ->selectRaw("strftime('%Y-%m', users.created_at) AS bucket, COUNT(*) AS total")
            ->groupBy('bucket')->pluck('total', 'bucket');

        for ($i = 0; $i < 6; $i++) {
            $months[] = ['label' => $cursor->format('M'), 'value' => (int) ($monthlyCounts[$cursor->format('Y-m')] ?? 0)];
            $cursor->addMonth();
        }

        $openJobs = (clone $jobs)->whereNull('archived_at')->where('is_draft', false)->whereNull('paused_at')->where('status', 'active');
        $submitted = (clone $applications)->whereNotNull('resume_path')->count();
        $meanClosure = (clone $jobs)->whereNotNull('closed_at')
            ->whereRaw('closed_at >= COALESCE(published_at, created_at)')
            ->selectRaw('AVG(julianday(closed_at) - julianday(COALESCE(published_at, created_at))) AS days')->value('days');

        $hireIds = Schema::hasTable('recruitment_stage_transitions')
            ? DB::table('recruitment_stage_transitions')->where('public_status', 'hired')
                ->when($start, fn (Builder $q) => $q->where('created_at', '>=', $start))
                ->select('application_id')
            : null;

        $totalHires = (clone $applications)->where(fn (Builder $q) => $q
            ->where('status', 'hired')
            ->when($hireIds, fn (Builder $withRecordedHires) => $withRecordedHires->orWhereIn('applications.id', $hireIds)))->count();

        return [
            'metrics' => [
                'users' => (clone $users)->count(),
                'candidates' => (int) ($byCabinet['seeker'] ?? 0),
                'employers' => (int) ($byCabinet['employer'] ?? 0),
                'users_active' => (clone $users)->whereNull('blocked_at')->count(),
                'users_blocked' => (clone $users)->whereNotNull('blocked_at')->count(),
                'companies' => (clone $companies)->count(),
                'companies_pending' => (clone $companies)->leftJoin('company_admin_reviews', 'company_admin_reviews.company_id', '=', 'companies.id')
                    ->whereNull('verified_at')
                    ->where(fn (Builder $q) => $q->whereNull('company_admin_reviews.status')->orWhereIn('company_admin_reviews.status', ['pending', 'documents_requested']))->count(),
                'jobs_active' => (clone $openJobs)->where('moderation_status', 'approved')
                    ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))->count(),
                'jobs_closed' => (clone $jobs)->whereNull('archived_at')->whereNull('paused_at')->where('is_draft', false)->where('status', 'closed')->count(),
                'jobs_expired' => (clone $openJobs)->where('expires_at', '<=', $now)->count(),
                'jobs_archived' => (clone $jobs)->whereNotNull('archived_at')->count(),
                'jobs_draft' => (clone $jobs)->whereNull('archived_at')->where('is_draft', true)->count(),
                'jobs_paused' => (clone $jobs)->whereNull('archived_at')->where('is_draft', false)->whereNotNull('paused_at')->count(),
                'applications' => (clone $applications)->count(),
                'submitted_resumes' => $submitted,
                'managed_resumes' => Schema::hasTable('candidate_resumes')
                    ? DB::table('candidate_resumes')->whereNull('deleted_at')->whereIn('user_id', (clone $users)->select('users.id'))
                        ->when($start, fn (Builder $q) => $q->where('created_at', '>=', $start))->count()
                    : null,
                'hires' => $totalHires,
                'average_days_to_close' => $meanClosure === null ? null : round((float) $meanClosure, 1),
                'reports_open' => $reports->where('status', 'open')->count(),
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

    private function start(string $period, Carbon $now): ?Carbon
    {
        return match ($period) {
            'today' => $now->copy()->startOfDay(),
            'week' => $now->copy()->startOfWeek(),
            'month' => $now->copy()->startOfMonth(),
            'year' => $now->copy()->startOfYear(),
            default => null,
        };
    }

    private function group(Builder $query, string $field): array
    {
        return $query->whereRaw("{$field} IS NOT NULL AND {$field} <> ''")
            ->selectRaw("{$field} AS label, COUNT(*) AS value")->groupByRaw($field)
            ->orderByDesc('value')->orderBy('label')->limit(8)->get()->all();
    }
}
