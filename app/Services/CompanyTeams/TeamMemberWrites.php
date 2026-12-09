<?php

namespace App\Services\CompanyTeams;

use App\Data\CompanyTeams\TeamMemberData;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Users\User;
use App\Services\Notifications\RecruitmentActivity;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class TeamMemberWrites
{
    private const FIELDS = ['role', 'position', 'permissions', 'active'];

    public function authorize(User $actor, Company $company): User
    {
        Company::query()->lockForUpdate()->findOrFail($company->id);
        $actor = User::query()->findOrFail($actor->id);
        abort_unless(CompanyAccess::hasAbility($actor, $company, CompanyAccess::TEAM_MANAGE), 403);

        return $actor;
    }

    public function editable(User $actor, Company $company, int $memberId): CompanyMember
    {
        $record = CompanyMember::query()->where('company_id', $company->id)->lockForUpdate()->findOrFail($memberId);
        abort_if($record->user_id === $actor->id || $record->user_id === $company->user_id, 403);
        abort_if($record->role === TeamMemberRole::CompanyAdministrator->value && ! CompanyAccess::isOwner($actor, $company), 403);

        return $record;
    }

    public function persist(User $actor, Company $company, CompanyMember $member, TeamMemberRole $role, TeamMemberData $changes): CompanyMember
    {
        abort_unless(in_array($role->value, CompanyAccess::rolesAllowedToDelegate($actor, $company), true), 403);
        if (array_diff($changes->attributes['permissions'] ?? [], CompanyAccess::delegableAbilities($actor, $company))) {
            throw ValidationException::withMessages(['permissions' => __('recruitment_validation.team.permissions')]);
        }

        if ($changes->jobIds !== null && $company->jobs()->whereKey($changes->jobIds)->count() !== count($changes->jobIds)) {
            throw ValidationException::withMessages(['job_ids' => __('recruitment_validation.team.company_jobs')]);
        }

        $created = ! $member->exists;
        $before = $member->only(self::FIELDS);
        $member->fill(['role' => $role->value, ...Arr::only($changes->attributes, ['position', 'permissions', 'active'])]);
        $memberChanged = $created || $member->isDirty();
        if ($memberChanged) {
            $member->save();
        }

        $jobChanges = $changes->jobIds === null ? [] : array_filter($member->jobs()->sync($changes->jobIds));
        if ($memberChanged || $jobChanges !== []) {
            $details = ['before' => $before, 'after' => $member->only(self::FIELDS)];
            if ($changes->jobIds !== null) {
                $details['job_ids'] = $changes->jobIds;
            }
            RecruitmentActivity::record($company->id, $actor->id, $created ? 'team.added' : 'team.updated', 'company_member', $member->id, $details);
        }

        return $member->load(['user:id,name,email', 'jobs:id,title']);
    }
}
