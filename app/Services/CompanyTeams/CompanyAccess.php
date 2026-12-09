<?php

namespace App\Services\CompanyTeams;

use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

final class CompanyAccess
{
    public const JOBS_VIEW = 'jobs.view';

    public const JOBS_MANAGE = 'jobs.manage';

    public const APPLICATIONS_VIEW = 'applications.view';

    public const APPLICATIONS_MANAGE = 'applications.manage';

    public const CANDIDATES_SEARCH = 'candidates.search';

    public const COMPANY_MANAGE = 'company.manage';

    public const TEAM_MANAGE = 'team.manage';

    public const ANALYTICS_VIEW = 'analytics.view';

    public const INTERVIEWS_MANAGE = 'interviews.manage';

    public const NOTES_VIEW = 'notes.view';

    public const SCORECARDS_WRITE = 'scorecards.write';

    public const TASKS_MANAGE = 'tasks.manage';

    public const TALENT_MANAGE = 'talent.manage';

    public const STAGES_MANAGE = 'stages.manage';

    public const OFFERS_VIEW = 'offers.view';

    public const OFFERS_MANAGE = 'offers.manage';

    public const OFFERS_APPROVE = 'offers.approve';

    public const ROLES = [
        TeamMemberRole::CompanyAdministrator->value, TeamMemberRole::HrManager->value, TeamMemberRole::Recruiter->value,
        TeamMemberRole::HiringManager->value, TeamMemberRole::Interviewer->value, TeamMemberRole::Viewer->value,
    ];

    public const ABILITIES = [
        self::JOBS_VIEW, self::JOBS_MANAGE, self::APPLICATIONS_VIEW, self::APPLICATIONS_MANAGE,
        self::CANDIDATES_SEARCH, self::COMPANY_MANAGE, self::TEAM_MANAGE, self::ANALYTICS_VIEW,
        self::INTERVIEWS_MANAGE, self::NOTES_VIEW, self::SCORECARDS_WRITE, self::TASKS_MANAGE,
        self::TALENT_MANAGE, self::STAGES_MANAGE, self::OFFERS_VIEW, self::OFFERS_MANAGE, self::OFFERS_APPROVE,
    ];

    private const ASSIGNED_ROLES = ['recruiter', 'hiring_manager', 'interviewer', 'viewer'];

    private const ROLE_ABILITIES = [
        'company_administrator' => self::ABILITIES,
        'hr_manager' => [
            self::JOBS_VIEW, self::JOBS_MANAGE, self::APPLICATIONS_VIEW, self::APPLICATIONS_MANAGE,
            self::CANDIDATES_SEARCH, self::ANALYTICS_VIEW, self::INTERVIEWS_MANAGE, self::NOTES_VIEW,
            self::SCORECARDS_WRITE, self::TASKS_MANAGE, self::TALENT_MANAGE, self::STAGES_MANAGE,
            self::OFFERS_VIEW, self::OFFERS_MANAGE,
        ],
        'recruiter' => [
            self::JOBS_VIEW, self::JOBS_MANAGE, self::APPLICATIONS_VIEW, self::APPLICATIONS_MANAGE,
            self::CANDIDATES_SEARCH, self::INTERVIEWS_MANAGE, self::NOTES_VIEW, self::TASKS_MANAGE,
            self::OFFERS_VIEW, self::OFFERS_MANAGE,
        ],
        'hiring_manager' => [
            self::JOBS_VIEW, self::APPLICATIONS_VIEW, self::APPLICATIONS_MANAGE, self::NOTES_VIEW,
            self::SCORECARDS_WRITE, self::INTERVIEWS_MANAGE, self::TASKS_MANAGE,
        ],
        'interviewer' => [self::JOBS_VIEW, self::APPLICATIONS_VIEW, self::SCORECARDS_WRITE],
        'viewer' => [self::JOBS_VIEW],
    ];

    private const JOB_SCOPED = [
        self::JOBS_VIEW, self::JOBS_MANAGE, self::APPLICATIONS_VIEW, self::APPLICATIONS_MANAGE,
        self::ANALYTICS_VIEW, self::INTERVIEWS_MANAGE, self::NOTES_VIEW, self::SCORECARDS_WRITE,
        self::TASKS_MANAGE, self::OFFERS_VIEW, self::OFFERS_MANAGE, self::OFFERS_APPROVE,
    ];

    private const COMPANY_WIDE = [self::COMPANY_MANAGE, self::TEAM_MANAGE, self::STAGES_MANAGE, self::TALENT_MANAGE];

    public static function companies(User $user): Builder
    {
        return Company::query()
            ->when(! $user->isEmployer() || $user->isBlocked(), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->where(fn (Builder $query) => $query->where('user_id', $user->id)
                ->orWhereIn('id', CompanyMember::query()->where('user_id', $user->id)->where('active', true)
                    ->whereIn('role', self::ROLES)->select('company_id')));
    }

    public static function resolve(User $user, ?int $companyId = null): ?Company
    {
        $query = self::companies($user);

        return $companyId === null
            ? $query->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$user->id])->orderBy('id')->first()
            : $query->find($companyId);
    }

    public static function membership(User $user, Company $company): ?CompanyMember
    {
        if (! $user->isEmployer() || $user->isBlocked()) {
            return null;
        }

        return CompanyMember::query()->where('company_id', $company->id)->where('user_id', $user->id)
            ->where('active', true)->whereIn('role', self::ROLES)->first();
    }

    public static function isOwner(User $user, Company $company): bool
    {
        return $user->isEmployer() && ! $user->isBlocked() && (int) $company->user_id === (int) $user->id;
    }

    public static function role(User $user, Company $company): ?string
    {
        return self::isOwner($user, $company) ? 'company_owner' : self::membership($user, $company)?->role;
    }

    public static function hasAbility(User $user, Company $company, string $ability): bool
    {
        if (! in_array($ability, self::ABILITIES, true)) {
            return false;
        }
        if (self::isOwner($user, $company)) {
            return true;
        }

        $member = self::membership($user, $company);
        if (! $member || (in_array($member->role, self::ASSIGNED_ROLES, true)
            && in_array($ability, self::COMPANY_WIDE, true))) {
            return false;
        }

        return in_array($ability, $member->permissions ?? [], true)
            || in_array($ability, self::ROLE_ABILITIES[$member->role], true);
    }

    public static function isAssignedOnly(User $user, Company $company): bool
    {
        return in_array(self::role($user, $company), self::ASSIGNED_ROLES, true);
    }

    public static function allows(User $user, Company $company, string $ability, ?int $jobId = null): bool
    {
        if (! self::hasAbility($user, $company, $ability)) {
            return false;
        }
        if ($jobId !== null && ! $company->jobs()->whereKey($jobId)->exists()) {
            return false;
        }
        if (! in_array($ability, self::JOB_SCOPED, true) || ! self::isAssignedOnly($user, $company)) {
            return true;
        }

        return $jobId !== null && self::assignedJobIds($user, $company)->where('job_id', $jobId)->exists();
    }

    public static function assignedJobIds(User $user, Company $company): QueryBuilder
    {
        return DB::table('company_member_jobs')->select('job_id')
            ->where('company_member_id', self::membership($user, $company)?->id);
    }

    public static function rolesAllowedToDelegate(User $actor, Company $company): array
    {
        return self::isOwner($actor, $company) ? self::ROLES : array_values(array_diff(self::ROLES, ['company_administrator']));
    }

    public static function delegableAbilities(User $actor, Company $company): array
    {
        return array_values(array_filter(self::ABILITIES, fn (string $ability) => self::hasAbility($actor, $company, $ability)));
    }
}
