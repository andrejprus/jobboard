<?php

namespace App\Queries\CompanyTeams;

use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Database\Eloquent\Collection;

final class CompanyTeam
{
    public function members(User $actor, Company $company, int $page): array
    {
        $owner = $company->user()->firstOrFail(['id', 'name', 'email']);
        $members = CompanyMember::query()->where('company_id', $company->id)
            ->with(['user:id,name,email', 'jobs:id,title'])->orderBy('id')->paginate(25, page: $page);

        return [
            'members' => $members,
            'owner' => $owner,
            'roles' => CompanyAccess::rolesAllowedToDelegate($actor, $company),
            'permissions' => CompanyAccess::delegableAbilities($actor, $company),
        ];
    }

    public function eligible(Company $company, int $jobId, string $ability): Collection
    {
        return User::query()->employers()->whereNull('blocked_at')->where(function ($query) use ($company) {
            $query->whereKey($company->user_id)->orWhereIn('id', CompanyMember::query()->where('company_id', $company->id)->where('active', true)->select('user_id'));
        })->orderBy('name')->get(['id', 'name', 'role', 'is_admin', 'blocked_at'])
            ->filter(fn (User $staff) => CompanyAccess::allows($staff, $company, $ability, $jobId))->values();
    }
}
