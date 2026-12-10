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
                ->orWhereIn('id', self::activeMemberships($user)->select('company_id')));
    }

    public static function activeMemberships(User $user): Builder
    {
        return CompanyMember::query()->where('user_id', $user->id)->where('active', true)
            ->whereIn('role', self::ROLES)
            ->when(! $user->isEmployer() || $user->isBlocked(), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    /** The optional job column belongs to the calling query and is chosen by server code. */
    public static function permittedCompanyIds(User $user, string $ability, ?string $jobIdColumn = null): Builder
    {
        $companies = Company::query()->select('companies.id');
        if (! $user->isEmployer() || $user->isBlocked() || ! in_array($ability, self::ABILITIES, true)) {
            return $companies->whereRaw('1 = 0');
        }

        $members = self::forAbility(
            self::activeMemberships($user)->selectRaw('1')->whereColumn('company_id', 'companies.id'),
            $ability, $jobIdColumn,
        );

        return $companies->where(fn (Builder $query) => $query->where('companies.user_id', $user->id)->orWhereExists($members));
    }

    public static function eligibleStaff(Company $company, ?int $jobId, string $ability): Builder
    {
        $users = User::query()->employers()->whereNull('blocked_at');
        if (! in_array($ability, self::ABILITIES, true)) {
            return $users->whereRaw('1 = 0');
        }

        $members = self::forAbility(
            CompanyMember::query()->selectRaw('1')->whereColumn('user_id', 'users.id')
                ->where('company_id', $company->id)->where('active', true),
            $ability, $jobId, restrictAssignments: $jobId !== null,
        );

        return $users->when($jobId !== null, fn (Builder $staff) => $staff
            ->whereExists($company->jobs()->whereKey($jobId)->selectRaw('1')->getQuery()))
            ->where(fn (Builder $allowed) => $allowed->whereKey($company->user_id)->orWhereExists($members));
    }

    private static function forAbility(Builder $members, string $ability, int|string|null $job, bool $restrictAssignments = true): Builder
    {
        $roles = array_keys(array_filter(self::ROLE_ABILITIES, fn (array $abilities) => in_array($ability, $abilities, true)));
        $members->whereIn('role', self::ROLES)
            ->where(fn (Builder $allowed) => $allowed->whereIn('role', $roles)->orWhereJsonContains('permissions', $ability));
        if (in_array($ability, self::COMPANY_WIDE, true)) {
            $members->whereNotIn('role', self::ASSIGNED_ROLES);
        }
        if ($restrictAssignments && in_array($ability, self::JOB_SCOPED, true)) {
            $members->where(function (Builder $scope) use ($job): void {
                $scope->whereNotIn('role', self::ASSIGNED_ROLES);
                if ($job !== null) {
                    $assignments = DB::table('company_member_jobs')->selectRaw('1')
                        ->whereColumn('company_member_id', 'company_members.id');
                    $scope->orWhereExists(is_int($job) ? $assignments->where('job_id', $job) : $assignments->whereColumn('job_id', $job));
                }
            });
        }

        return $members;
    }

    public static function resolve(User $user, ?int $companyId = null): ?Company
    {
        return $companyId === null ? self::defaultCompany($user)->first() : self::companies($user)->find($companyId);
    }

    public static function defaultCompanyId(User $user): ?int
    {
        return self::defaultCompany($user)->value('id');
    }

    private static function defaultCompany(User $user): Builder
    {
        return self::companies($user)->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$user->id])->orderBy('id');
    }

    public static function membership(User $user, Company $company): ?CompanyMember
    {
        if (! $user->isEmployer() || $user->isBlocked()) {
            return null;
        }

        return self::activeMemberships($user)->where('company_id', $company->id)->first(['id', 'role', 'permissions', 'company_id']);
    }

    public static function isOwner(User $user, Company $company): bool
    {
        return $user->isEmployer() && ! $user->isBlocked() && (int) $company->user_id === (int) $user->id;
    }

    public static function role(User $user, Company $company): ?string
    {
        return self::isOwner($user, $company) ? TeamMemberRole::CompanyOwner->value : self::membership($user, $company)?->role;
    }

    public static function hasAbility(User $user, Company $company, string $ability): bool
    {
        if (! in_array($ability, self::ABILITIES, true)) {
            return false;
        }
        if (self::isOwner($user, $company)) {
            return true;
        }

        return self::memberHasAbility(self::membership($user, $company), $ability);
    }

    public static function isAssignedOnly(User $user, Company $company): bool
    {
        return in_array(self::role($user, $company), self::ASSIGNED_ROLES, true);
    }

    public static function allows(User $user, Company $company, string $ability, ?int $jobId = null): bool
    {
        $owner = self::isOwner($user, $company);
        $member = $owner ? null : self::membership($user, $company);
        if (! in_array($ability, self::ABILITIES, true) || (! $owner && ! self::memberHasAbility($member, $ability))) {
            return false;
        }
        if ($jobId !== null && ! $company->jobs()->whereKey($jobId)->exists()) {
            return false;
        }
        if (! in_array($ability, self::JOB_SCOPED, true) || ! in_array($member?->role, self::ASSIGNED_ROLES, true)) {
            return true;
        }

        return $jobId !== null && self::memberJobs($member?->id)->where('job_id', $jobId)->exists();
    }

    public static function assignedJobIds(User $user, Company $company): QueryBuilder
    {
        return self::memberJobs(self::membership($user, $company)?->id);
    }

    public static function rolesAllowedToDelegate(User $actor, Company $company): array
    {
        return self::isOwner($actor, $company) ? self::ROLES : array_values(array_diff(self::ROLES, ['company_administrator']));
    }

    public static function delegableAbilities(User $actor, Company $company): array
    {
        return self::summary($actor, $company, self::isOwner($actor, $company) ? null : self::membership($actor, $company))['abilities'];
    }

    /** Pass only an active membership selected for this user and company. */
    public static function summary(User $actor, Company $company, ?CompanyMember $member): array
    {
        if (self::isOwner($actor, $company)) {
            return ['role' => TeamMemberRole::CompanyOwner->value, 'abilities' => self::ABILITIES, 'can_create_jobs' => true];
        }

        $role = $member?->role;
        $abilities = array_values(array_filter(self::ABILITIES, fn (string $ability) => self::memberHasAbility($member, $ability)));

        return [
            'role' => $role,
            'abilities' => $abilities,
            'can_create_jobs' => ! in_array($role, self::ASSIGNED_ROLES, true) && in_array(self::JOBS_MANAGE, $abilities, true),
        ];
    }

    private static function memberHasAbility(?CompanyMember $member, string $ability): bool
    {
        return $member !== null
            && (! in_array($member->role, self::ASSIGNED_ROLES, true) || ! in_array($ability, self::COMPANY_WIDE, true))
            && (in_array($ability, $member->permissions ?? [], true) || in_array($ability, self::ROLE_ABILITIES[$member->role], true));
    }

    private static function memberJobs(?int $memberId): QueryBuilder
    {
        return DB::table('company_member_jobs')->select('job_id')->where('company_member_id', $memberId);
    }
}
