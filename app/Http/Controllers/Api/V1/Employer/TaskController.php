<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Models\User;
use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use App\Support\Recruitment\RecruitmentActivity;
use App\Support\Recruitment\RecruitmentScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class TaskController
{
    private const STATUSES = ['open', 'in_progress', 'done'];

    public function index(Request $request, CompanyContext $context): JsonResponse
    {
        $scope = $this->scope($request, $context);
        $data = $request->validate([
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'assigned_to' => ['nullable', 'integer', 'min:1'],
        ]);
        $results = $this->query($scope)
            ->when(isset($data['status']), fn (Builder $query) => $query->where('status', $data['status']))
            ->when(isset($data['assigned_to']), fn (Builder $query) => $query->where('assigned_to', $data['assigned_to']))
            ->orderByRaw("CASE WHEN status = 'done' THEN 1 ELSE 0 END")
            ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_at')->latest('id')->paginate(30);

        return response()->json(['data' => $results->items(), 'meta' => [
            'current_page' => $results->currentPage(),
            'last_page' => $results->lastPage(),
            'total' => $results->total(),
        ]]);
    }

    public function store(Request $request, CompanyContext $context): JsonResponse
    {
        $scope = $this->scope($request, $context);
        $data = $this->validate($request, $scope);

        return DB::transaction(function () use ($scope, $data) {
            $id = DB::table('recruitment_tasks')->insertGetId([
                ...$data, 'company_id' => $scope->company->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'task.created', 'task', $id);

            return response()->json(['data' => $this->query($scope)->find($id)], 201);
        });
    }

    public function update(Request $request, CompanyContext $context, int $task): JsonResponse
    {
        $scope = $this->scope($request, $context);

        return DB::transaction(function () use ($scope, $request, $task) {
            $record = $this->query($scope)->where('id', $task)->lockForUpdate()->first();
            abort_if(! $record, 404);
            $data = $this->validate($request, $scope, (array) $record);
            $this->query($scope)->where('id', $task)->update([...$data, 'updated_at' => now()]);
            RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'task.updated', 'task', $task, ['status' => $data['status']]);

            return response()->json(['data' => $this->query($scope)->find($task)]);
        });
    }

    private function scope(Request $request, CompanyContext $context): RecruitmentScope
    {
        return new RecruitmentScope($context->require(CompanyAccess::TASKS_MANAGE), $request->user());
    }

    private function query(RecruitmentScope $scope): Builder
    {
        return DB::table('recruitment_tasks')->where('company_id', $scope->company->id)
            ->when(CompanyAccess::isAssignedOnly($scope->actor, $scope->company),
                fn (Builder $query) => $query->whereIn('job_id', $scope->jobs(CompanyAccess::TASKS_MANAGE)->select('id')));
    }

    private function validate(Request $request, RecruitmentScope $scope, array $original = []): array
    {
        $data = validator([
            'priority' => 'normal', 'status' => 'open', ...$original, ...$request->all(),
        ], [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:4000'],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'status' => ['required', Rule::in(self::STATUSES)],
            'due_at' => ['nullable', 'date'],
            'job_id' => ['nullable', 'integer', 'min:1'],
            'application_id' => ['nullable', 'integer', 'min:1'],
            'assigned_to' => ['nullable', 'integer', 'min:1'],
        ])->validate();
        if (isset($data['application_id'])) {
            $application = $scope->applications(CompanyAccess::TASKS_MANAGE)->find($data['application_id']);
            if (! $application || (isset($data['job_id']) && (int) $data['job_id'] !== (int) $application->job_id)) {
                throw ValidationException::withMessages(['application_id' => 'Choose an application for the selected vacancy.']);
            }
            $data['job_id'] = $application->job_id;
        }

        $job = $data['job_id'] ?? null;
        if ($job === null && CompanyAccess::isAssignedOnly($scope->actor, $scope->company)) {
            throw ValidationException::withMessages(['job_id' => 'Choose a vacancy assigned to you.']);
        }
        if ($job !== null && ! $scope->jobs(CompanyAccess::TASKS_MANAGE)->whereKey($job)->exists()) {
            throw ValidationException::withMessages(['job_id' => 'Choose a vacancy available in this company.']);
        }

        if (isset($data['assigned_to'])) {
            $member = User::find($data['assigned_to']);
            if (! $member || ! CompanyAccess::allows($member, $scope->company, CompanyAccess::TASKS_MANAGE, $job === null ? null : (int) $job)) {
                throw ValidationException::withMessages(['assigned_to' => 'Choose a team member allowed to manage this task.']);
            }
        }

        $data['due_at'] = isset($data['due_at']) ? Carbon::parse($data['due_at'])->utc() : null;

        return $data;
    }
}
