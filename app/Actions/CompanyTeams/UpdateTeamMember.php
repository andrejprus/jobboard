<?php

namespace App\Actions\CompanyTeams;

use App\Data\CompanyTeams\TeamMemberData;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Users\User;
use App\Services\CompanyTeams\TeamMemberWrites;
use Illuminate\Support\Facades\DB;

final class UpdateTeamMember
{
    public function __construct(private readonly TeamMemberWrites $members) {}

    public function __invoke(User $actor, Company $company, int $memberId, TeamMemberData $changes): CompanyMember
    {
        return DB::transaction(function () use ($actor, $company, $memberId, $changes) {
            [$actor, $company] = $this->members->authorize($actor, $company);
            $member = $this->members->editable($actor, $company, $memberId);
            $role = $member->role;
            abort_unless($role !== null && $role !== TeamMemberRole::CompanyOwner, 403);

            return $this->members->persist($actor, $company, $member, $role, $changes);
        }, attempts: 3);
    }
}
