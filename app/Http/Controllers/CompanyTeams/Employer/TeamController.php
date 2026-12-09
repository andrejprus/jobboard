<?php

namespace App\Http\Controllers\CompanyTeams\Employer;

use App\Actions\CompanyTeams\ChangeTeamMemberRole;
use App\Actions\CompanyTeams\InviteTeamMember;
use App\Actions\CompanyTeams\UpdateTeamMember;
use App\Data\CompanyTeams\TeamMemberData;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Http\Requests\Companies\CompanyPageRequest;
use App\Http\Requests\CompanyTeams\EligibleTeamMembersRequest;
use App\Http\Requests\CompanyTeams\InviteTeamMemberRequest;
use App\Http\Requests\CompanyTeams\UpdateTeamMemberRequest;
use App\Http\Resources\CompanyTeams\CompanyTeamResource;
use App\Http\Resources\CompanyTeams\TeamMemberResource;
use App\Queries\CompanyTeams\CompanyTeam;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use Illuminate\Http\JsonResponse;

final class TeamController
{
    public function index(CompanyPageRequest $request, CompanyContext $context, CompanyTeam $team): CompanyTeamResource
    {
        $company = $context->require($request->user(), $request->companyId(), CompanyAccess::TEAM_MANAGE);

        return new CompanyTeamResource($team->members($request->user(), $company, $request->pageNumber()));
    }

    public function eligible(EligibleTeamMembersRequest $request, CompanyTeam $team): JsonResponse
    {
        $company = $request->scope()->company;
        $data = $request->validated();
        $jobId = (int) $data['job_id'];
        abort_unless(CompanyAccess::allows($request->user(), $company, CompanyAccess::JOBS_VIEW, $jobId), 404);

        $users = $team->eligible($company, $jobId, $data['ability'] ?? CompanyAccess::APPLICATIONS_MANAGE);

        return response()->json(['data' => $users->map->only(['id', 'name'])]);
    }

    public function store(InviteTeamMemberRequest $request, InviteTeamMember $invite): JsonResponse
    {
        $data = $request->validated();
        $member = $invite($request->user(), $request->scope()->company, $data['email'], TeamMemberRole::from($data['role']), TeamMemberData::fromValidated($data));

        return (new TeamMemberResource($member))->response()->setStatusCode(201);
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
