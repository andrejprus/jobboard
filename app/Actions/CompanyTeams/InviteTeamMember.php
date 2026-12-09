<?php

namespace App\Actions\CompanyTeams;

use App\Data\CompanyTeams\TeamMemberData;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\TeamMemberWrites;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InviteTeamMember
{
    public function __construct(private readonly TeamMemberWrites $members) {}

    public function __invoke(User $actor, Company $company, string $email, TeamMemberRole $role, TeamMemberData $changes): CompanyMember
    {
        try {
            return DB::transaction(function () use ($actor, $company, $email, $role, $changes) {
                $actor = $this->members->authorize($actor, $company);
                $user = $this->eligibleEmployer($email);
                if (! $user || CompanyAccess::isOwner($user, $company)) {
                    throw ValidationException::withMessages(['email' => __('recruitment_validation.team.employer_email')]);
                }

                $member = CompanyMember::query()->firstOrNew(['company_id' => $company->id, 'user_id' => $user->id]);
                abort_if($member->exists, 409, __('recruitment_validation.team.duplicate_member'));
                $member->forceFill(['active' => true, 'permissions' => [], 'joined_at' => now()]);

                return $this->members->persist($actor, $company, $member, $role, $changes);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            $user = $this->eligibleEmployer($email);
            abort_if($user && CompanyMember::query()->where(['company_id' => $company->id, 'user_id' => $user->id])->exists(),
                409, __('recruitment_validation.team.duplicate_member'));

            throw $exception;
        }
    }

    private function eligibleEmployer(string $email): ?User
    {
        return User::query()->employers()->whereNull('blocked_at')->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->first();
    }
}
