<?php

namespace App\Actions\CompanyTeams;

use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyInvitation;
use App\Models\Users\User;
use App\Services\CompanyTeams\TeamMemberWrites;
use App\Services\Notifications\RecruitmentActivity;
use Illuminate\Support\Facades\DB;

final readonly class RevokeTeamInvitation
{
    public function __construct(private TeamMemberWrites $members) {}

    public function handle(User $actor, Company $company, int $invitationId): void
    {
        DB::transaction(function () use ($actor, $company, $invitationId): void {
            [$actor, $company] = $this->members->authorize($actor, $company);
            $invitation = CompanyInvitation::query()->where('company_id', $company->id)->lockForUpdate()->findOrFail($invitationId);
            if (! $invitation->status()->isTerminal()) {
                $invitation->update(['revoked_at' => now()]);
                RecruitmentActivity::record($company->id, $actor->id, 'team.invitation_revoked', 'company_invitation', $invitation->id);
            }
        }, attempts: 3);
    }
}
