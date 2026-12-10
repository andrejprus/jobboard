<?php

namespace App\Services\CompanyTeams;

use App\Enums\CompanyTeams\CompanyPermission;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

final class CompanyAccess
{
    public const JOBS_VIEW = CompanyPermission::JobsView->value;

    public const JOBS_MANAGE = CompanyPermission::JobsManage->value;

    public const APPLICATIONS_VIEW = CompanyPermission::ApplicationsView->value;

    public const APPLICATIONS_MANAGE = CompanyPermission::ApplicationsManage->value;

    public const CANDIDATES_SEARCH = CompanyPermission::CandidatesSearch->value;

    public const COMPANY_MANAGE = CompanyPermission::CompanyManage->value;

    public const TEAM_MANAGE = CompanyPermission::TeamManage->value;

    public const ANALYTICS_VIEW = CompanyPermission::AnalyticsView->value;

    public const INTERVIEWS_MANAGE = CompanyPermission::InterviewsManage->value;

    public const NOTES_VIEW = CompanyPermission::NotesView->value;

    public const SCORECARDS_WRITE = CompanyPermission::ScorecardsWrite->value;

    public const TASKS_MANAGE = CompanyPermission::TasksManage->value;

    public const TALENT_MANAGE = CompanyPermission::TalentManage->value;

    public const STAGES_MANAGE = CompanyPermission::StagesManage->value;

    public const OFFERS_VIEW = CompanyPermission::OffersView->value;

    public const OFFERS_MANAGE = CompanyPermission::OffersManage->value;

    public const OFFERS_APPROVE = CompanyPermission::OffersApprove->value;

    private const ROLE_ABILITIES = [
        TeamMemberRole::HrManager->value => [
            CompanyPermission::JobsView, CompanyPermission::JobsManage, CompanyPermission::ApplicationsView, CompanyPermission::ApplicationsManage,
            CompanyPermission::CandidatesSearch, CompanyPermission::AnalyticsView, CompanyPermission::InterviewsManage, CompanyPermission::NotesView,
            CompanyPermission::ScorecardsWrite, CompanyPermission::TasksManage, CompanyPermission::TalentManage, CompanyPermission::StagesManage,
            CompanyPermission::OffersView, CompanyPermission::OffersManage,
        ],
        TeamMemberRole::Recruiter->value => [
            CompanyPermission::JobsView, CompanyPermission::JobsManage, CompanyPermission::ApplicationsView, CompanyPermission::ApplicationsManage,
            CompanyPermission::CandidatesSearch, CompanyPermission::InterviewsManage, CompanyPermission::NotesView, CompanyPermission::TasksManage,
            CompanyPermission::OffersView, CompanyPermission::OffersManage,
        ],
        TeamMemberRole::HiringManager->value => [
            CompanyPermission::JobsView, CompanyPermission::ApplicationsView, CompanyPermission::ApplicationsManage, CompanyPermission::NotesView,
            CompanyPermission::ScorecardsWrite, CompanyPermission::InterviewsManage, CompanyPermission::TasksManage,
        ],
        TeamMemberRole::Interviewer->value => [CompanyPermission::JobsView, CompanyPermission::ApplicationsView, CompanyPermission::ScorecardsWrite],
        TeamMemberRole::Viewer->value => [CompanyPermission::JobsView],
    ];

    private const JOB_SCOPED = [
        CompanyPermission::JobsView, CompanyPermission::JobsManage, CompanyPermission::ApplicationsView, CompanyPermission::ApplicationsManage,
        CompanyPermission::AnalyticsView, CompanyPermission::InterviewsManage, CompanyPermission::NotesView, CompanyPermission::ScorecardsWrite,
        CompanyPermission::TasksManage, CompanyPermission::OffersView, CompanyPermission::OffersManage, CompanyPermission::OffersApprove,
    ];

    private const COMPANY_WIDE = [CompanyPermission::CompanyManage, CompanyPermission::TeamManage, CompanyPermission::StagesManage, CompanyPermission::TalentManage];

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
            ->whereIn('role', TeamMemberRole::delegable())
            ->when(! $user->isEmployer() || $user->isBlocked(), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    /** The optional job column belongs to the calling query and is chosen by server code. */
    public static function permittedCompanyIds(User $user, CompanyPermission|string $ability, ?string $jobIdColumn = null): Builder
    {
        $companies = Company::query()->select('companies.id');
        $ability = self::permission($ability);
        if (! $user->isEmployer() || $user->isBlocked() || $ability === null) {
            return $companies->whereRaw('1 = 0');
        }

        $members = self::forAbility(
            self::activeMemberships($user)->selectRaw('1')->whereColumn('company_id', 'companies.id'),
            $ability, $jobIdColumn,
        );

        return $companies->where(fn (Builder $query) => $query->where('companies.user_id', $user->id)->orWhereExists($members));
    }

    public static function eligibleStaff(Company $company, ?int $jobId, CompanyPermission|string $ability): Builder
    {
        $users = User::query()->employers()->whereNull('blocked_at');
        $ability = self::permission($ability);
        if ($ability === null) {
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

    private static function forAbility(Builder $members, CompanyPermission $ability, int|string|null $job, bool $restrictAssignments = true): Builder
    {
        $roles = [
            TeamMemberRole::CompanyAdministrator->value,
            ...array_keys(array_filter(self::ROLE_ABILITIES, fn (array $abilities) => in_array($ability, $abilities, true))),
        ];
        $members->whereIn('role', TeamMemberRole::delegable())
            ->where(fn (Builder $allowed) => $allowed->whereIn('role', $roles)->orWhereJsonContains('permissions', $ability->value));
        if (in_array($ability, self::COMPANY_WIDE, true)) {
            $members->whereNotIn('role', TeamMemberRole::assignedOnly());
        }
        if ($restrictAssignments && in_array($ability, self::JOB_SCOPED, true)) {
            $members->where(function (Builder $scope) use ($job): void {
                $scope->whereNotIn('role', TeamMemberRole::assignedOnly());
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

    public static function role(User $user, Company $company): ?TeamMemberRole
    {
        return self::isOwner($user, $company) ? TeamMemberRole::CompanyOwner : self::membership($user, $company)?->role;
    }

    public static function hasAbility(User $user, Company $company, CompanyPermission|string $ability): bool
    {
        $ability = self::permission($ability);
        if ($ability === null) {
            return false;
        }
        if (self::isOwner($user, $company)) {
            return true;
        }

        return self::memberHasAbility(self::membership($user, $company), $ability);
    }

    public static function isAssignedOnly(User $user, Company $company): bool
    {
        return self::role($user, $company)?->isAssignedOnly() ?? false;
    }

    public static function allows(User $user, Company $company, CompanyPermission|string $ability, ?int $jobId = null): bool
    {
        $owner = self::isOwner($user, $company);
        $member = $owner ? null : self::membership($user, $company);
        $ability = self::permission($ability);
        if ($ability === null || (! $owner && ! self::memberHasAbility($member, $ability))) {
            return false;
        }
        if ($jobId !== null && ! $company->jobs()->whereKey($jobId)->exists()) {
            return false;
        }
        if (! in_array($ability, self::JOB_SCOPED, true) || ! $member?->role->isAssignedOnly()) {
            return true;
        }

        return $jobId !== null && self::memberJobs($member?->id)->where('job_id', $jobId)->exists();
    }

    public static function assignedJobIds(User $user, Company $company): QueryBuilder
    {
        return self::memberJobs(self::membership($user, $company)?->id);
    }

    /** @return list<TeamMemberRole> */
    public static function rolesAllowedToDelegate(User $actor, Company $company): array
    {
        return self::isOwner($actor, $company)
            ? TeamMemberRole::delegable()
            : array_values(array_filter(TeamMemberRole::delegable(), fn (TeamMemberRole $role) => $role !== TeamMemberRole::CompanyAdministrator));
    }

    public static function delegableAbilities(User $actor, Company $company): array
    {
        return self::summary($actor, $company, self::isOwner($actor, $company) ? null : self::membership($actor, $company))['abilities'];
    }

    /** Pass only an active membership selected for this user and company. */
    public static function summary(User $actor, Company $company, ?CompanyMember $member): array
    {
        if (self::isOwner($actor, $company)) {
            return ['role' => TeamMemberRole::CompanyOwner->value, 'abilities' => array_column(CompanyPermission::cases(), 'value'), 'can_create_jobs' => true];
        }

        $role = $member?->role;
        $abilities = array_column(array_filter(CompanyPermission::cases(), fn (CompanyPermission $ability) => self::memberHasAbility($member, $ability)), 'value');

        return [
            'role' => $role?->value,
            'abilities' => $abilities,
            'can_create_jobs' => ! $role?->isAssignedOnly() && in_array(self::JOBS_MANAGE, $abilities, true),
        ];
    }

    private static function memberHasAbility(?CompanyMember $member, CompanyPermission $ability): bool
    {
        $role = $member?->role;

        return $role !== null
            && (! $role->isAssignedOnly() || ! in_array($ability, self::COMPANY_WIDE, true))
            && ($role === TeamMemberRole::CompanyAdministrator
                || $member->permissions?->containsStrict($ability)
                || in_array($ability, self::ROLE_ABILITIES[$role->value] ?? [], true));
    }

    private static function permission(CompanyPermission|string $ability): ?CompanyPermission
    {
        return $ability instanceof CompanyPermission ? $ability : CompanyPermission::tryFrom($ability);
    }

    private static function memberJobs(?int $memberId): QueryBuilder
    {
        return DB::table('company_member_jobs')->select('job_id')->where('company_member_id', $memberId);
    }
}
