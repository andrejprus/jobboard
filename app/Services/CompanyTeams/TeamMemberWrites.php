<?php

namespace App\Services\CompanyTeams;

use App\Data\CompanyTeams\TeamMemberData;
use App\Enums\CompanyTeams\CompanyMembershipStatus;
use App\Enums\CompanyTeams\CompanyPermission;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Users\User;
use App\Services\Notifications\RecruitmentActivity;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class TeamMemberWrites
{
    private const FIELDS = ['role', 'position', 'department_id', 'permissions', 'active', 'location_id', 'membership_status', 'is_public_contact'];

    /** @return array{User, Company} */
    public function authorize(User $actor, Company $selection): array
    {
        $company = Company::query()->lockForUpdate()->findOrFail($selection->id);
        $actor = User::query()->findOrFail($actor->id);
        abort_unless(CompanyAccess::hasAbility($actor, $company, CompanyAccess::TEAM_MANAGE), 403);

        return [$actor, $company];
    }

    public function editable(User $actor, Company $company, int $memberId): CompanyMember
    {
        $record = CompanyMember::query()->where('company_id', $company->id)->lockForUpdate()->findOrFail($memberId);
        abort_if($record->user_id === $actor->id || $record->user_id === $company->user_id, 403);
        abort_if($record->role === TeamMemberRole::CompanyAdministrator && ! CompanyAccess::isOwner($actor, $company), 403);

        return $record;
    }

    public function validate(User $actor, Company $company, TeamMemberRole $role, TeamMemberData $changes): void
    {
        abort_unless(in_array($role, CompanyAccess::rolesAllowedToDelegate($actor, $company), true), 403);
        if (array_diff($changes->attributes['permissions'] ?? [], CompanyAccess::delegableAbilities($actor, $company))) {
            throw ValidationException::withMessages(['permissions' => __('recruitment_validation.team.permissions')]);
        }

        if ($changes->jobIds !== null && $company->jobs()->whereKey($changes->jobIds)->count() !== count($changes->jobIds)) {
            throw ValidationException::withMessages(['job_ids' => __('recruitment_validation.team.company_jobs')]);
        }

        $department = $changes->attributes['department_id'] ?? null;
        if ($department !== null && ! JobFormDepartment::query()->where(['id' => $department, 'company_id' => $company->id])->exists()) {
            throw ValidationException::withMessages(['department_id' => __('recruitment_validation.team.department')]);
        }
        $office = $changes->attributes['location_id'] ?? null;
        if ($office !== null && ! $company->offices()->whereKey($office)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['location_id' => __('recruitment_validation.team.department')]);
        }
    }

    public function persist(User $actor, Company $company, CompanyMember $member, TeamMemberRole $role, TeamMemberData $changes, ?User $participant = null): CompanyMember
    {
        $this->validate($actor, $company, $role, $changes);
        $created = ! $member->exists;
        $before = $this->auditValues($member);
        $attributes = Arr::only($changes->attributes, ['position', 'department_id', 'permissions', 'active', 'location_id', 'membership_status']);
        if (isset($attributes['membership_status'])) {
            $state = CompanyMembershipStatus::from($attributes['membership_status']);
            $attributes['active'] = $state === CompanyMembershipStatus::Active;
        } elseif (isset($attributes['active'])) {
            $state = $attributes['active'] ? CompanyMembershipStatus::Active : CompanyMembershipStatus::Inactive;
        }
        if (isset($state)) {
            $attributes['membership_status'] = $state;
        }
        if (array_key_exists('is_public_contact', $changes->attributes)) {
            $member->forceFill(['is_public_contact' => false]);
        }
        if (isset($attributes['permissions'])) {
            $attributes['permissions'] = array_map(CompanyPermission::from(...), $attributes['permissions']);
        }
        $member->fill(['role' => $role, ...$attributes]);
        $memberChanged = $created || $member->isDirty();
        if ($memberChanged) {
            $member->save();
        }

        $jobChanges = $changes->jobIds === null ? [] : array_filter($member->jobs()->sync($changes->jobIds));
        if ($memberChanged || $jobChanges !== []) {
            $details = ['before' => $before, 'after' => $this->auditValues($member)];
            if ($changes->jobIds !== null) {
                $details['job_ids'] = $changes->jobIds;
            }
            RecruitmentActivity::record($company->id, ($participant ?? $actor)->id, $created ? 'team.invitation_accepted' : 'team.updated', 'company_member', $member->id, $details);
        }

        return $member->load(['user:id,name,email,role,is_admin,is_demo,avatar_asset_id', 'jobs:id,title']);
    }

    private function auditValues(CompanyMember $member): array
    {
        return [
            ...$member->only(self::FIELDS),
            'role' => $member->role?->value,
            'membership_status' => $member->status()->value,
            'permissions' => $member->permissions?->map(fn (CompanyPermission $permission) => $permission->value)->all(),
        ];
    }
}
