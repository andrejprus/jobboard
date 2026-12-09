<?php

namespace App\Services\Users;

use App\Filters\BooleanSearch;
use App\Models\Audit\AuditLog;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Moderation\Report;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AdminUsers
{
    public function paginate(array $filters, int $pageSize, int $page): LengthAwarePaginator
    {
        return $this->catalog($filters)->paginate($pageSize, page: $page);
    }

    public function catalog(array $filters): Builder
    {
        $query = User::query()->select('users.*')->withCount('applications')->addSelect([
            'reports_count' => Report::query()->selectRaw('count(*)')->where('reportable_type', (new User)->getMorphClass())->whereColumn('reportable_id', 'users.id'),
            'administrative_actions_count' => AuditLog::query()->selectRaw('count(*)')->where('subject_type', (new User)->getMorphClass())->whereColumn('subject_id', 'users.id'),
            'jobs_count' => JobListing::query()->selectRaw('count(*)')->join('companies', 'companies.id', '=', 'job_listings.company_id')->whereColumn('companies.user_id', 'users.id'),
        ]);

        if (Schema::hasTable('candidate_profiles')) {
            $query->leftJoin('candidate_profiles', 'candidate_profiles.user_id', '=', 'users.id')->addSelect('candidate_profiles.data as profile_data');
            foreach (['country', 'locale'] as $field) {
                if (isset($filters[$field])) {
                    $query->where("candidate_profiles.data->{$field}", $filters[$field]);
                }
            }
        }

        if ($search = $filters['search'] ?? null) {
            $query->where(function (Builder $q) use ($search) {
                BooleanSearch::whereContains($q, 'users.name', $search);
                BooleanSearch::whereContains($q, 'users.email', $search, 'or');
                if (ctype_digit($search)) {
                    $q->orWhere('users.id', (int) $search);
                }
            });
        }

        match ($filters['role'] ?? null) {
            'candidate' => $query->candidates(),
            'employer' => $query->employers(),
            'admin' => $query->where('is_admin', true),
            default => null,
        };

        match ($filters['status'] ?? null) {
            'active' => $query->whereNull('blocked_at'),
            'blocked' => $query->whereNotNull('blocked_at'),
            default => null,
        };

        $column = match ($filters['sort'] ?? 'created_at') {
            'id' => 'users.id',
            'name' => 'users.name',
            'email' => 'users.email',
            'status' => 'users.blocked_at',
            default => 'users.created_at',
        };

        return $query->orderBy($column, $filters['direction'] ?? 'desc')->latest('users.id');
    }

    public function sessionSummary(User $user): array
    {
        if (config('session.driver') !== 'database') {
            return ['available' => false, 'sessions' => []];
        }

        $sessions = DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->timestamp)
            ->orderByDesc('last_activity')->limit(50)->get(['last_activity']);

        return [
            'available' => true,
            'sessions' => $sessions->map(fn ($row) => ['last_activity_at' => gmdate(DATE_ATOM, $row->last_activity)]),
        ];
    }

    public function linkedCompanies(User $user): array
    {
        $companies = Company::query()->where('user_id', $user->id);
        if (Schema::hasTable('company_members')) {
            $companies->orWhereIn('id', DB::table('company_members')->where('user_id', $user->id)->select('company_id'));
        }

        return $companies->orderBy('name')->limit(50)->get(['id', 'name'])->toArray();
    }
}
