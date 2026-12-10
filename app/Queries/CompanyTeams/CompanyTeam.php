<?php

namespace App\Queries\CompanyTeams;

use App\Enums\CompanyTeams\CompanyPermission;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyInvitation;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

final class CompanyTeam
{
    public function members(User $actor, Company $company, int $page): array
    {
        $owner = $company->user()->firstOrFail(['id', 'name', 'email']);
        $members = CompanyMember::query()->where('company_id', $company->id)
            ->where('user_id', '<>', $company->user_id)
            ->with(['user:id,name,email', 'jobs:id,title'])
            ->addSelect(['department_name' => DB::table('job_form_departments')->select('name')
                ->whereColumn('id', 'company_members.department_id')->where('company_id', $company->id)->limit(1)])
            ->orderBy('id')->paginate(25, page: $page);
        $canViewAssignments = CompanyAccess::hasAbility($actor, $company, CompanyAccess::APPLICATIONS_VIEW);
        if ($canViewAssignments && $members->isNotEmpty()) {
            $counts = DB::table('recruitment_cases')->where('company_id', $company->id)
                ->whereIn('assigned_to', $members->pluck('user_id'))->groupBy('assigned_to')
                ->selectRaw('assigned_to, count(*) as total')->pluck('total', 'assigned_to');
            foreach ($members as $member) {
                $member->setAttribute('assigned_candidates_count', $counts->get($member->user_id, 0));
            }
        }

        return [
            'members' => $members,
            'owner' => $owner,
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
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ];
    }

    public function departments(Company $company, int $page): LengthAwarePaginator
    {
        return DB::table('job_form_departments')->where('company_id', $company->id)->orderBy('name')->orderBy('id')
            ->paginate(50, ['id', 'name'], page: $page);
    }

    public function invitations(Company $company, int $page): LengthAwarePaginator
    {
        return CompanyInvitation::query()->where('company_id', $company->id)->latest('updated_at')->orderByDesc('id')
            ->paginate(25, page: $page);
    }

    public function history(Company $company, int $page): LengthAwarePaginator
    {
        return DB::table('recruitment_activities as activity')
            ->leftJoin('users as actors', 'actors.id', '=', 'activity.actor_id')
            ->leftJoin('company_members as member', fn ($join) => $join
                ->on('member.company_id', '=', 'activity.company_id')->on('member.id', '=', 'activity.subject_id')
                ->where('activity.subject_type', 'company_member'))
            ->leftJoin('users as subject_user', 'subject_user.id', '=', 'member.user_id')
            ->leftJoin('company_invitations as invitation', fn ($join) => $join
                ->on('invitation.company_id', '=', 'activity.company_id')->on('invitation.id', '=', 'activity.subject_id')
                ->where('activity.subject_type', 'company_invitation'))
            ->where('activity.company_id', $company->id)
            ->whereIn('activity.subject_type', ['company_member', 'company_invitation', 'company_ownership'])
            ->select(['activity.id', 'activity.action', 'activity.subject_type', 'activity.subject_id', 'activity.details', 'activity.created_at', 'actors.name as actor'])
            ->selectRaw('COALESCE(subject_user.name, invitation.email) AS subject')
            ->orderByDesc('activity.id')->paginate(25, page: $page);
    }

    public function assignments(Company $company, int $memberId, int $page): LengthAwarePaginator
    {
        $member = $company->members()->findOrFail($memberId, ['id', 'user_id']);

        return DB::table('recruitment_cases as cases')
            ->join('applications', 'applications.id', '=', 'cases.application_id')
            ->join('users as candidates', 'candidates.id', '=', 'applications.user_id')
            ->join('job_listings as jobs', 'jobs.id', '=', 'applications.job_id')
            ->where('cases.company_id', $company->id)->where('jobs.company_id', $company->id)
            ->where('cases.assigned_to', $member->user_id)
            ->select(['cases.application_id', 'candidates.name as candidate_name', 'jobs.title as job_title'])
            ->orderByDesc('cases.id')->paginate(25, page: $page);
    }

    public function eligible(Company $company, int $jobId, CompanyPermission $ability, int $page): Paginator
    {
        return CompanyAccess::eligibleStaff($company, $jobId, $ability)->orderBy('name')->orderBy('id')
            ->simplePaginate(50, ['id', 'name'], page: $page);
    }
}
