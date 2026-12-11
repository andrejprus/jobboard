<?php

namespace App\Actions\CompanyTeams;

use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Users\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class UpdateOwnTeamProfile
{
    public function handle(Company $company, User $actor, array $fields): CompanyMember
    {
        return DB::transaction(function () use ($company, $actor, $fields) {
            $selected = Company::query()->lockForUpdate()->findOrFail($company->id);
            $account = User::query()->findOrFail($actor->id);
            abort_unless($account->isEmployer() && ! $account->isBlocked(), 403);
            $member = $selected->members()->where('user_id', $account->id)->enabled()->lockForUpdate()->firstOrFail();
            $member->forceFill(Arr::only($fields, CompanyMember::SELF_PROFILE_FIELDS))->save();

            return $member;
        }, attempts: 3);
    }
}
