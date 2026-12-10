<?php

namespace App\Actions\CompanyTeams;

use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Notifications\RecruitmentActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TransferCompanyOwnership
{
    public function handle(User $actor, Company $selection, int $memberId): void
    {
        DB::transaction(function () use ($actor, $selection, $memberId): void {
            $company = Company::query()->lockForUpdate()->findOrFail($selection->id);
            $owner = User::query()->findOrFail($actor->id);
            abort_unless(CompanyAccess::isOwner($owner, $company), 403);

            $member = $company->members()->with('user')->lockForUpdate()->findOrFail($memberId);
            $nextOwner = $member->user;
            if (! $member->active || $member->role !== TeamMemberRole::CompanyAdministrator->value
                || $nextOwner->id === $owner->id || ! $nextOwner->isEmployer() || $nextOwner->isBlocked() || ! $nextOwner->hasVerifiedEmail()) {
                throw ValidationException::withMessages(['member_id' => __('recruitment_validation.team.transfer_target')]);
            }

            $company->forceFill(['user_id' => $nextOwner->id])->save();
            RecruitmentActivity::record($company->id, $owner->id, 'team.ownership_transferred', 'company_ownership', $company->id, [
                'previous_owner_id' => $owner->id, 'owner_id' => $nextOwner->id,
            ]);
        }, attempts: 3);
    }
}
