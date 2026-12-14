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
    /** @return array{records: LengthAwarePaginator<int, User>, role_counts: array<string, int>} */
    public function paginate(array $filters, int $pageSize, int $page): array
    {
        $selected = $filters['role'] ?? null;
        unset($filters['role']);
        $base = $this->catalog($filters);
        $counts = [];
        foreach (Cabinet::cases() as $role) {
            $counts[$role->value] = $this->byRole(clone $base, $role)->count();
        }
        // The account schema requires a role. Admins have a stored role too, but belong to just one cabinet.
        $counts = ['all' => array_sum($counts), ...$counts];
        $records = $this->byRole($base, $selected === null ? null : Cabinet::from($selected))
            ->paginate($pageSize, page: $page, total: $counts[$selected ?? 'all']);

        return ['records' => $records, 'role_counts' => $counts];
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function byRole(Builder $query, ?Cabinet $role): Builder
    {
        return match ($role) {
            Cabinet::Candidate => $query->candidates(),
            Cabinet::Employer => $query->employers(),
            Cabinet::Admin => $query->where('is_admin', true),
            null => $query,
        };
    }

    /** @return Builder<User> */
    public function catalog(array $filters): Builder
    {
        $query = User::query()->withCount(['applications', 'reports', 'administrativeActions', 'ownedJobs as jobs_count']);

        if (Schema::hasTable((new Profile)->getTable())) {
            $query->withAggregate('careerProfile as profile_data', 'data');
            if (isset($filters['locale'])) {
                $query->where(fn (Builder $q) => $q->where('preferred_locale', $filters['locale'])
                    ->orWhere(fn (Builder $legacy) => $legacy->candidates()->whereNull('preferred_locale')
                        ->whereRelation('careerProfile', 'data->locale', $filters['locale'])));
            }
            if (isset($filters['country'])) {
                $query->where(fn (Builder $q) => $q->where('country_code', strtoupper($filters['country']))
                    ->orWhere(fn (Builder $profile) => $profile->candidates()
                        ->whereRelation('careerProfile', 'data->country', $filters['country'])));
            }
        }

        if (isset($filters['search']) && $filters['search'] !== '') {
            $search = $filters['search'];
            $query->where(function (Builder $q) use ($search) {
                BooleanSearch::whereContains($q, $q->qualifyColumn('name'), $search);
                BooleanSearch::whereContains($q, $q->qualifyColumn('email'), $search, 'or');
                if (ctype_digit($search)) {
                    $q->orWhere((new User)->qualifyColumn('id'), (int) $search);
                }
            });
        }

        $this->byRole($query, isset($filters['role']) ? Cabinet::from($filters['role']) : null);

        match (isset($filters['status']) ? AccountStatus::tryFrom($filters['status']) : null) {
            AccountStatus::Active => $query->accountAvailable(),
            AccountStatus::Blocked => $query->where(fn (Builder $q) => $q->whereNotNull('blocked_at')->orWhereNotNull('account_deleted_at')),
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
