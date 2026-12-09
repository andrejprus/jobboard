<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Http\Requests\Employer\TeamMemberRequest;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use App\Support\Recruitment\RecruitmentActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class TeamController
{
    public function index(Request $request, CompanyContext $context): JsonResponse
    {
        $company = $context->require(CompanyAccess::TEAM_MANAGE);
        $owner = $company->user()->firstOrFail(['id', 'name', 'email']);
        $members = CompanyMember::query()->where('company_id', $company->id)
            ->with(['user:id,name,email', 'jobs:id,title'])->orderBy('id')->paginate(25)->withQueryString();

        return response()->json([
            'data' => $members->getCollection()->map(fn (CompanyMember $member) => $this->row($member)),
            'owner' => ['user' => $owner->only(['id', 'name', 'email']), 'role' => 'company_owner'],
            'roles' => CompanyAccess::rolesAllowedToDelegate($request->user(), $company),
            'permissions' => $this->delegable($request->user(), $company),
            'meta' => ['current_page' => $members->currentPage(), 'last_page' => $members->lastPage(), 'total' => $members->total()],
        ]);
    }

    public function eligible(Request $request, CompanyContext $context): JsonResponse
    {
        $company = $context->require(CompanyAccess::JOBS_VIEW);
        $data = $request->validate([
            'job_id' => ['required', 'integer', 'min:1'],
            'ability' => ['nullable', Rule::in([CompanyAccess::APPLICATIONS_MANAGE, CompanyAccess::APPLICATIONS_VIEW, CompanyAccess::TASKS_MANAGE])],
        ]);
        $jobId = (int) $data['job_id'];
        abort_unless(CompanyAccess::allows($request->user(), $company, CompanyAccess::JOBS_VIEW, $jobId), 404);
        $ability = $data['ability'] ?? CompanyAccess::APPLICATIONS_MANAGE;
        $users = User::query()->employers()->whereNull('blocked_at')->where(function ($query) use ($company) {
            $query->whereKey($company->user_id)->orWhereIn('id', CompanyMember::query()->where('company_id', $company->id)->where('active', true)->select('user_id'));
        })->orderBy('name')->get(['id', 'name', 'role', 'is_admin', 'blocked_at'])
            ->filter(fn (User $staff) => CompanyAccess::allows($staff, $company, $ability, $jobId))->values()
            ->map(fn (User $staff) => $staff->only(['id', 'name']));

        return response()->json(['data' => $users]);
    }

    public function store(TeamMemberRequest $request, CompanyContext $context): JsonResponse
    {
        $company = $context->require(CompanyAccess::TEAM_MANAGE);
        $data = $request->validated();
        $user = User::query()->employers()->whereNull('blocked_at')->whereRaw('LOWER(email) = ?', [mb_strtolower($data['email'])])->first();
        if (! $user || CompanyAccess::isOwner($user, $company)) {
            throw ValidationException::withMessages(['email' => 'Use the email address of another active employer account.']);
        }

        $member = DB::transaction(function () use ($request, $company, $user, $data) {
            $member = CompanyMember::query()->firstOrNew(['company_id' => $company->id, 'user_id' => $user->id]);
            abort_if($member->exists, 409, 'This account already has a membership in the company.');
            $member->forceFill(['active' => true, 'permissions' => [], 'joined_at' => now()]);

            return $this->persist($request->user(), $company, $member, $data);
        });

        return response()->json(['data' => $this->row($member)], 201);
    }

    public function update(TeamMemberRequest $request, CompanyContext $context, int $member): JsonResponse
    {
        $company = $context->require(CompanyAccess::TEAM_MANAGE);

        $record = DB::transaction(function () use ($request, $company, $member) {
            $record = CompanyMember::query()->where('company_id', $company->id)->lockForUpdate()->findOrFail($member);
            abort_if($record->user_id === $request->user()->id || $record->user_id === $company->user_id, 403);
            abort_if($record->role === 'company_administrator' && ! CompanyAccess::isOwner($request->user(), $company), 403);

            return $this->persist($request->user(), $company, $record, $request->validated());
        });

        return response()->json(['data' => $this->row($record)]);
    }

    private function persist(User $actor, Company $company, CompanyMember $member, array $data): CompanyMember
    {
        $role = $data['role'] ?? $member->role;
        abort_unless(in_array($role, CompanyAccess::rolesAllowedToDelegate($actor, $company), true), 403);
        if (array_diff($data['permissions'] ?? [], $this->delegable($actor, $company))) {
            throw ValidationException::withMessages(['permissions' => 'You cannot delegate these permissions.']);
        }

        if (isset($data['job_ids']) && $company->jobs()->whereKey($data['job_ids'])->count() !== count($data['job_ids'])) {
            throw ValidationException::withMessages(['job_ids' => 'Assign only vacancies in this company.']);
        }

        $action = $member->exists ? 'team.updated' : 'team.added';
        $before = $member->only(['role', 'position', 'permissions', 'active']);
        $member->fill(Arr::only($data, ['role', 'position', 'permissions', 'active']));
        $member->save();
        if (isset($data['job_ids'])) {
            $member->jobs()->sync($data['job_ids']);
        }

        RecruitmentActivity::record($company->id, $actor->id, $action, 'company_member', $member->id, [
            'before' => $before,
            'after' => $member->only(['role', 'position', 'permissions', 'active']),
            ...Arr::only($data, ['job_ids']),
        ]);

        return $member->load(['user:id,name,email', 'jobs:id,title']);
    }

    private function delegable(User $actor, Company $company): array
    {
        return array_values(array_filter(CompanyAccess::ABILITIES, fn (string $ability) => CompanyAccess::hasAbility($actor, $company, $ability)));
    }

    private function row(CompanyMember $member): array
    {
        return [
            ...$member->only(['id', 'role', 'position', 'active', 'permissions']),
            'joined_at' => $member->joined_at->toIso8601String(),
            'user' => $member->user->only(['id', 'name', 'email']),
            'jobs' => $member->jobs->map(fn ($job) => $job->only(['id', 'title'])),
        ];
    }
}
