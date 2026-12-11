<?php

namespace App\Actions\CompanyTeams;

use App\Data\CompanyTeams\TeamMemberData;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Exceptions\ApiProblem;
use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyInvitation;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\TeamMemberWrites;
use App\Services\Notifications\RecruitmentActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InviteTeamMember
{
    public function __construct(private readonly TeamMemberWrites $members) {}

    /** @return array{CompanyInvitation, string} */
    public function __invoke(User $actor, Company $company, string $email, TeamMemberRole $role, TeamMemberData $changes): array
    {
        $token = bin2hex(random_bytes(32));

        return DB::transaction(function () use ($actor, $company, $email, $role, $changes, $token): array {
            [$actor, $company] = $this->members->authorize($actor, $company);
            $employers = User::query()->employers()->whereNull('blocked_at');
            $user = BooleanSearch::whereCaseInsensitiveEquals($employers, 'email', mb_strtolower($email))->first();
            if ($user === null || CompanyAccess::isOwner($user, $company)) {
                throw ValidationException::withMessages(['email' => __('recruitment_validation.team.employer_email')]);
            }

            ApiProblem::when($company->members()->where('user_id', $user->id)->exists(), 409, 'recruitment_validation.team.duplicate_member');
            $this->members->validate($actor, $company, $role, $changes);
            $invitation = CompanyInvitation::query()->firstOrNew(['company_id' => $company->id, 'user_id' => $user->id]);
            ApiProblem::when($invitation->exists && ! $invitation->status()->isTerminal(), 409, 'recruitment_validation.team.pending_invitation');
            $invitation->fill([
                'invited_by' => $actor->id,
                'email' => mb_strtolower($user->email),
                'role' => $role,
                'token_hash' => hash('sha256', $token),
                'member_data' => [...$changes->attributes, 'job_ids' => $changes->jobIds],
                'expires_at' => now()->addDays(3),
                'accepted_at' => null,
                'revoked_at' => null,
            ])->save();
            RecruitmentActivity::record($company->id, $actor->id, 'team.invited', 'company_invitation', $invitation->id);

            return [$invitation, $token];
        }, attempts: 3);
    }
}
