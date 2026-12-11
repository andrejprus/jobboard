<?php

namespace App\Services\CompanyTeams;

use App\Enums\CompanyTeams\CompanyPermission;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;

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
        TeamMemberRole::Director->value => [
            CompanyPermission::JobsView, CompanyPermission::JobsManage, CompanyPermission::ApplicationsView,
            CompanyPermission::AnalyticsView, CompanyPermission::OffersView, CompanyPermission::OffersApprove,
        ],
        TeamMemberRole::Analyst->value => [CompanyPermission::JobsView, CompanyPermission::AnalyticsView],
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

    /** @return Builder<Company> */
    public static function companies(User $user): Builder
    {
        return Company::query()
            ->when(! $user->isEmployer() || $user->isBlocked(), fn (Builder $query) => $query->whereKey([]))
            ->where(fn (Builder $query) => $query->where('user_id', $user->id)
                ->orWhereIn('id', self::activeMemberships($user)->select('company_id')));
    }

    /** @return Builder<CompanyMember> */
    public static function activeMemberships(User $user): Builder
    {
        return CompanyMember::query()->where('user_id', $user->id)->enabled()
            ->whereIn('role', TeamMemberRole::delegable())
            ->when(! $user->isEmployer() || $user->isBlocked(), fn (Builder $query) => $query->whereKey([]));
    }

    /** The optional job column belongs to the calling query and is chosen by server code. */
    public static function permittedCompanyIds(User $user, CompanyPermission|string $ability, ?string $jobIdColumn = null): Builder
    {
        $company = new Company;
        $companies = Company::query()->select($company->getQualifiedKeyName());
        $ability = self::permission($ability);
        if (! $user->isEmployer() || $user->isBlocked() || $ability === null) {
            return $companies->whereKey([]);
        }

        $members = self::forAbility(
            self::activeMemberships($user)->select('id')->whereColumn('company_id', $company->getQualifiedKeyName()),
            $ability, $jobIdColumn,
        );

        return $companies->where(fn (Builder $query) => $query->where($company->qualifyColumn('user_id'), $user->id)->orWhereExists($members));
    }

    public static function eligibleStaff(Company $company, ?int $jobId, CompanyPermission|string $ability): Builder
    {
        $users = User::query()->employers()->whereNull('blocked_at');
        $ability = self::permission($ability);
        if ($ability === null) {
            return $users->whereKey([]);
        }

        $members = self::forAbility(
            CompanyMember::query()->select('id')->whereColumn('user_id', $users->getModel()->getQualifiedKeyName())
                ->where('company_id', $company->id)->enabled(),
            $ability, $jobId, restrictAssignments: $jobId !== null,
        );

        return $users->when($jobId !== null, fn (Builder $staff) => $staff
            ->whereExists(JobListing::query()->where('company_id', $company->id)->whereKey($jobId)->select('id')))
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
                    $scope->orWhereHas('jobAssignments', fn (Builder $assignments) => is_int($job)
                        ? $assignments->where('job_id', $job)
                        : $assignments->whereColumn('job_id', $job));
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

    /** @return Builder<Company> */
    private static function defaultCompany(User $user): Builder
    {
        return self::companies($user)
            ->withExists(['user as owned_by_actor' => fn (Builder $owner) => $owner->whereKey($user->id)])
            ->orderByDesc('owned_by_actor')->orderBy('id');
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

        return $jobId !== null && self::memberJobs($member->id)->whereKey($jobId)->exists();
    }

    /** @return Builder<JobListing> */
    public static function assignedJobIds(User $user, Company $company): Builder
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

    /** @return Builder<JobListing> */
    private static function memberJobs(?int $memberId): Builder
    {
        return JobListing::query()->select('id')->whereHas('assignedMembers', fn (Builder $members) => $members->whereKey($memberId));
    }
}
