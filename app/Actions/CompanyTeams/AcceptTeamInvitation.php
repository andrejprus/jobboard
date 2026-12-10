<?php

namespace App\Actions\CompanyTeams;

use App\Data\CompanyTeams\TeamMemberData;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyInvitation;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\TeamMemberWrites;
use Illuminate\Support\Facades\DB;

final readonly class AcceptTeamInvitation
{
    public function __construct(private TeamMemberWrites $members) {}

    public function handle(User $recipient, #[\SensitiveParameter] string $token): CompanyMember
    {
        $hash = hash('sha256', $token);
        $selection = CompanyInvitation::query()->where(['token_hash' => $hash, 'user_id' => $recipient->id])->firstOrFail(['company_id']);
        abort_unless($recipient->hasVerifiedEmail(), 403);

        return DB::transaction(function () use ($recipient, $hash, $selection): CompanyMember {
            $company = Company::query()->lockForUpdate()->findOrFail($selection->company_id);
            $invitation = CompanyInvitation::query()->where(['token_hash' => $hash, 'user_id' => $recipient->id, 'company_id' => $company->id])
                ->lockForUpdate()->firstOrFail();
            $account = User::query()->findOrFail($recipient->id);
            abort_unless($account->isEmployer() && ! $account->isBlocked() && $account->hasVerifiedEmail(), 403);
            abort_unless($invitation->email === mb_strtolower($account->email), 404);
            ApiProblem::when($invitation->status() !== 'pending', 410, 'recruitment_validation.team.invitation_unavailable');

            $inviter = User::find($invitation->invited_by);
            ApiProblem::when(! $inviter || ! CompanyAccess::hasAbility($inviter, $company, CompanyAccess::TEAM_MANAGE),
                410, 'recruitment_validation.team.invitation_unavailable');
            $member = $company->members()->firstOrNew(['user_id' => $account->id]);
            ApiProblem::when($member->exists || CompanyAccess::isOwner($account, $company), 409, 'recruitment_validation.team.duplicate_member');
            $member->forceFill(['active' => true, 'permissions' => [], 'joined_at' => now()]);
            $changes = TeamMemberData::fromValidated(array_replace($invitation->member_data, ['active' => true]));
            $member = $this->members->persist($inviter, $company, $member, TeamMemberRole::from($invitation->role), $changes, $account);
            $invitation->update(['accepted_at' => now()]);

            return $member;
        }, attempts: 3);
    }
}
