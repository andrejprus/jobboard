<?php

namespace App\Http\Controllers\CompanyTeams\Employer;

use App\Actions\CompanyTeams\AcceptTeamInvitation;
use App\Actions\CompanyTeams\ChangeTeamMemberRole;
use App\Actions\CompanyTeams\InviteTeamMember;
use App\Actions\CompanyTeams\RevokeTeamInvitation;
use App\Actions\CompanyTeams\TransferCompanyOwnership;
use App\Actions\CompanyTeams\UpdateOwnTeamProfile;
use App\Actions\CompanyTeams\UpdateTeamMember;
use App\Data\CompanyTeams\TeamMemberData;
use App\Enums\CompanyTeams\CompanyPermission;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Http\Requests\Companies\CompanyPageRequest;
use App\Http\Requests\CompanyTeams\AcceptTeamInvitationRequest;
use App\Http\Requests\CompanyTeams\EligibleTeamMembersRequest;
use App\Http\Requests\CompanyTeams\InviteTeamMemberRequest;
use App\Http\Requests\CompanyTeams\TransferTeamOwnershipRequest;
use App\Http\Requests\CompanyTeams\UpdateOwnTeamProfileRequest;
use App\Http\Requests\CompanyTeams\UpdateTeamMemberRequest;
use App\Http\Resources\CompanyTeams\CompanyTeamResource;
use App\Http\Resources\CompanyTeams\EligibleTeamMemberResource;
use App\Http\Resources\CompanyTeams\OwnTeamProfileResource;
use App\Http\Resources\CompanyTeams\TeamActivityResource;
use App\Http\Resources\CompanyTeams\TeamAssignmentResource;
use App\Http\Resources\CompanyTeams\TeamInvitationPreviewResource;
use App\Http\Resources\CompanyTeams\TeamInvitationResource;
use App\Http\Resources\CompanyTeams\TeamMemberResource;
use App\Http\Resources\Jobs\JobDepartmentResource;
use App\Queries\Avatars\NotificationAvatars;
use App\Queries\Avatars\VisibleAvatar;
use App\Queries\CompanyTeams\CompanyTeam;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class TeamController
{
    public function index(CompanyPageRequest $request, CompanyContext $context, CompanyTeam $team): CompanyTeamResource
    {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::TEAM_MANAGE);

        return new CompanyTeamResource($team->members($request->user(), $company, $request->pageNumber()));
    }

    public function eligible(EligibleTeamMembersRequest $request, CompanyTeam $team): AnonymousResourceCollection
    {
        $company = $request->scope()->company;
        $data = $request->validated();
        $jobId = (int) $data['job_id'];
        abort_unless(CompanyAccess::allows($request->user(), $company, CompanyAccess::JOBS_VIEW, $jobId), 404);

        $ability = isset($data['ability']) ? CompanyPermission::from($data['ability']) : CompanyPermission::ApplicationsManage;
        $users = $team->eligible($company, $jobId, $ability, (int) ($data['page'] ?? 1))
            ->appends(['company_id' => $company->id, ...$data]);

        return EligibleTeamMemberResource::collection($users);
    }

    public function store(InviteTeamMemberRequest $request, InviteTeamMember $invite): JsonResponse
    {
        $data = $request->validated();
        [$invitation, $token] = $invite($request->user(), $request->scope()->company, $data['email'], TeamMemberRole::from($data['role']), TeamMemberData::fromValidated($data));

        return (new TeamInvitationResource($invitation))->withToken($token)->response()
            ->setStatusCode(201)->header('Cache-Control', 'private, no-store');
    }

    public function preview(AcceptTeamInvitationRequest $request, CompanyTeam $team): TeamInvitationPreviewResource
    {
        return new TeamInvitationPreviewResource($team->preview($request->user(), $request->validated('token')));
    }

    public function accept(AcceptTeamInvitationRequest $request, AcceptTeamInvitation $accept): JsonResponse
    {
        $member = $accept->handle($request->user(), $request->validated('token'));

        return (new TeamMemberResource($member))->response()->setStatusCode(201);
    }

    public function departments(CompanyPageRequest $request, CompanyContext $context, CompanyTeam $team): AnonymousResourceCollection
    {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::TEAM_MANAGE);

        return JobDepartmentResource::collection($team->departments($company, $request->pageNumber())->appends($request->validated()));
    }

    public function invitations(CompanyPageRequest $request, CompanyContext $context, CompanyTeam $team): AnonymousResourceCollection
    {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::TEAM_MANAGE);

        return TeamInvitationResource::collection($team->invitations($company, $request->pageNumber())->appends($request->validated()));
    }

    public function revoke(CompanyPageRequest $request, int $invitation, CompanyContext $context, RevokeTeamInvitation $revoke): Response
    {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::TEAM_MANAGE);
        $revoke->handle($request->user(), $company, $invitation);

        return response()->noContent();
    }

    public function history(CompanyPageRequest $request, CompanyContext $context, CompanyTeam $team, NotificationAvatars $avatars): AnonymousResourceCollection
    {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::TEAM_MANAGE);

        $history = $team->history($company, $request->pageNumber())->appends($request->validated());
        $avatars->attach($history->getCollection(), $request->user(), $company);

        return TeamActivityResource::collection($history);
    }

    public function assignments(CompanyPageRequest $request, int $member, CompanyContext $context, CompanyTeam $team, VisibleAvatar $avatars): AnonymousResourceCollection
    {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::TEAM_MANAGE);
        abort_unless(CompanyAccess::hasAbility($request->user(), $company, CompanyAccess::APPLICATIONS_VIEW), 403);

        $assignments = $team->assignments($company, $member, $request->pageNumber())->appends($request->validated());
        $avatars->attachCandidates($assignments->getCollection(), $request->user(), $company);

        return TeamAssignmentResource::collection($assignments);
    }

    public function transfer(TransferTeamOwnershipRequest $request, TransferCompanyOwnership $transfer): Response
    {
        $transfer->handle($request->user(), $request->scope()->company, $request->safe()->integer('member_id'));

        return response()->noContent();
    }

    public function updateOwnProfile(UpdateOwnTeamProfileRequest $request, UpdateOwnTeamProfile $update): OwnTeamProfileResource
    {
        $scope = $request->scope();

        return new OwnTeamProfileResource($update->handle($scope->company, $scope->actor, $request->validated()));
    }

    public function update(UpdateTeamMemberRequest $request, int $member, ChangeTeamMemberRole $changeRole, UpdateTeamMember $update): JsonResponse
    {
        $data = TeamMemberData::fromValidated($request->validated());
        $actor = $request->user();
        $company = $request->scope()->company;
        $role = $request->validated('role');
        $record = $role === null
            ? $update($actor, $company, $member, $data)
            : $changeRole($actor, $company, $member, TeamMemberRole::from($role), $data);

        return (new TeamMemberResource($record))->response()->setStatusCode(200);
    }
}
