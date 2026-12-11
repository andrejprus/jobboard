<?php

namespace App\Queries\CompanyTeams;

use App\Enums\CompanyTeams\CompanyPermission;
use App\Exceptions\ApiProblem;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyInvitation;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Notifications\RecruitmentActivity;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;

final class CompanyTeam
{
    public function members(User $actor, Company $company, int $page): array
    {
        $owner = $company->user()->firstOrFail(['id', 'name', 'email', 'role', 'is_admin', 'is_demo', 'avatar_asset_id']);
        $canViewAssignments = CompanyAccess::hasAbility($actor, $company, CompanyAccess::APPLICATIONS_VIEW);
        $members = $company->members()
            ->where('user_id', '<>', $company->user_id)
            ->with(['user:id,name,email,role,is_admin,is_demo,avatar_asset_id', 'jobs:id,title'])
            ->withAggregate(['department as department_name' => fn (Builder $department) => $department->where('company_id', $company->id)], 'name')
            ->when($canViewAssignments, fn (Builder $members) => $members->withCount([
                'casesAssignedToUser as assigned_candidates_count' => fn (Builder $cases) => $cases->where('company_id', $company->id),
            ]))
            ->orderBy('id')->paginate(25, page: $page);

        return [
            'members' => $members,
            'owner' => $owner,
            'office_options' => $company->offices()->where('is_active', true)->orderBy('name')->orderBy('id')
                ->limit(50)->get(['id', 'name'])->map(fn ($office) => ['value' => $office->id, 'label' => $office->name]),
            'roles' => CompanyAccess::rolesAllowedToDelegate($actor, $company),
            'can_transfer' => CompanyAccess::isOwner($actor, $company),
            'can_view_assignments' => $canViewAssignments,
            'permissions' => CompanyAccess::delegableAbilities($actor, $company),
        ];
    }

    public function preview(User $recipient, #[\SensitiveParameter] string $token): array
    {
        $invitation = CompanyInvitation::query()->where([
            'token_hash' => hash('sha256', $token),
            'user_id' => $recipient->id,
            'email' => mb_strtolower($recipient->email),
        ])->firstOrFail();
        abort_unless($recipient->hasVerifiedEmail(), 403);
        $company = Company::query()->findOrFail($invitation->company_id, ['id', 'name', 'user_id']);
        $inviter = User::find($invitation->invited_by);
        ApiProblem::when($invitation->status()->isTerminal() || ! $inviter
            || ! CompanyAccess::hasAbility($inviter, $company, CompanyAccess::TEAM_MANAGE), 410, 'recruitment_validation.team.invitation_unavailable');

        return [
            'company' => $company,
            'role' => $invitation->role,
            'expires_at' => Carbon::parse($invitation->expires_at)->toIso8601String(),
        ];
    }

    /** @return LengthAwarePaginator<int, JobFormDepartment> */
    public function departments(Company $company, int $page): LengthAwarePaginator
    {
        return JobFormDepartment::query()->whereBelongsTo($company)->orderBy('name')->orderBy('id')
            ->paginate(50, ['id', 'name'], page: $page);
    }

    public function invitations(Company $company, int $page): LengthAwarePaginator
    {
        return CompanyInvitation::query()->where('company_id', $company->id)->latest('updated_at')->orderByDesc('id')
            ->paginate(25, page: $page);
    }

    /** @return LengthAwarePaginator<int, RecruitmentActivity> */
    public function history(Company $company, int $page): LengthAwarePaginator
    {
        $records = RecruitmentActivity::query()->where('company_id', $company->id)
            ->whereIn('subject_type', ['company_member', 'company_invitation', 'company_ownership'])
            ->with('actor:id,name')->orderByDesc('id')
            ->paginate(25, ['id', 'action', 'actor_id', 'subject_type', 'subject_id', 'details', 'created_at'], page: $page);

        $subjects = $records->getCollection()->groupBy('subject_type');
        $memberIds = $subjects->get('company_member', collect())->pluck('subject_id')->unique()->all();
        $invitationIds = $subjects->get('company_invitation', collect())->pluck('subject_id')->unique()->all();
        $members = $memberIds === [] ? collect() : $company->members()->whereKey($memberIds)
            ->with('user:id,name')->get(['id', 'user_id'])->keyBy('id');
        $invitations = $invitationIds === [] ? collect() : CompanyInvitation::query()->where('company_id', $company->id)
            ->whereKey($invitationIds)->pluck('email', 'id');

        return $records->through(static fn (RecruitmentActivity $activity): RecruitmentActivity => $activity
            ->setAttribute('avatar_actor_id', $activity->actor_id)
            ->setAttribute('actor', $activity->actor?->name)
            ->setAttribute('subject', match ($activity->subject_type) {
                'company_member' => $members->get($activity->subject_id)?->user?->name,
                'company_invitation' => $invitations->get($activity->subject_id),
                default => null,
            }));
    }

    /** @return LengthAwarePaginator<int, RecruitmentCase> */
    public function assignments(Company $company, int $memberId, int $page): LengthAwarePaginator
    {
        $member = CompanyMember::query()->whereBelongsTo($company)->findOrFail($memberId, ['id', 'user_id']);

        return RecruitmentCase::query()->where('company_id', $company->id)->where('assigned_to', $member->user_id)
            ->whereHas('application', fn (Builder $applications) => $applications->has('user')->whereRelation('job', 'company_id', $company->id))
            ->with(['application:id,user_id,job_id', 'application.user:id,name', 'application.job:id,title'])
            ->orderByDesc('id')->paginate(25, ['id', 'application_id'], page: $page)
            ->through(static fn (RecruitmentCase $case): RecruitmentCase => $case
                ->setAttribute('candidate_id', $case->application?->user_id)
                ->setAttribute('candidate_name', $case->application?->user?->name)
                ->setAttribute('job_title', $case->application?->job?->title));
    }

    public function eligible(Company $company, int $jobId, CompanyPermission $ability, int $page): Paginator
    {
        return CompanyAccess::eligibleStaff($company, $jobId, $ability)->orderBy('name')->orderBy('id')
            ->simplePaginate(50, ['id', 'name'], page: $page);
    }
}
