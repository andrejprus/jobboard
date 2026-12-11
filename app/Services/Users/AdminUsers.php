<?php

namespace App\Services\Users;

use App\Enums\Identity\Cabinet;
use App\Enums\System\SortDirection;
use App\Enums\Users\AccountStatus;
use App\Enums\Users\UserCatalogSort;
use App\Filters\BooleanSearch;
use App\Models\CandidateProfiles\Profile;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Users\DatabaseSession;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;

final class AdminUsers
{
    public function paginate(array $filters, int $pageSize, int $page): LengthAwarePaginator
    {
        return $this->catalog($filters)->paginate($pageSize, page: $page);
    }

    public function catalog(array $filters): Builder
    {
        $query = User::query()->withCount(['applications', 'reports', 'administrativeActions', 'ownedJobs as jobs_count']);

        if (Schema::hasTable((new Profile)->getTable())) {
            $query->withAggregate('careerProfile as profile_data', 'data');
            foreach (['country', 'locale'] as $field) {
                if (isset($filters[$field])) {
                    $query->whereRelation('careerProfile', 'data->'.$field, $filters[$field]);
                }
            }
        }

        if ($search = $filters['search'] ?? null) {
            $query->where(function (Builder $q) use ($search) {
                BooleanSearch::whereContains($q, $q->qualifyColumn('name'), $search);
                BooleanSearch::whereContains($q, $q->qualifyColumn('email'), $search, 'or');
                if (ctype_digit($search)) {
                    $q->orWhere((new User)->qualifyColumn('id'), (int) $search);
                }
            });
        }

        match (isset($filters['role']) ? Cabinet::from($filters['role']) : null) {
            Cabinet::Candidate => $query->candidates(),
            Cabinet::Employer => $query->employers(),
            Cabinet::Admin => $query->where('is_admin', true),
            default => null,
        };

        match (isset($filters['status']) ? AccountStatus::tryFrom($filters['status']) : null) {
            AccountStatus::Active => $query->whereNull('blocked_at'),
            AccountStatus::Blocked => $query->whereNotNull('blocked_at'),
            default => null,
        };

        $sort = isset($filters['sort']) ? UserCatalogSort::from($filters['sort']) : UserCatalogSort::CreatedAt;
        $direction = isset($filters['direction']) ? SortDirection::from($filters['direction']) : SortDirection::Desc;

        return $query->orderBy($sort->column(), $direction->value)->latest((new User)->qualifyColumn('id'));
    }

    public function sessionSummary(User $user): array
    {
        if (config('session.driver') !== 'database') {
            return ['available' => false, 'sessions' => []];
        }

        $sessions = DatabaseSession::on(config('session.connection'))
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
        if (Schema::hasTable((new CompanyMember)->getTable())) {
            $companies->orWhereHas('members', fn (Builder $member) => $member->where('user_id', $user->id));
        }

        return $companies->orderBy('name')->limit(50)->get(['id', 'name'])->toArray();
    }
}
