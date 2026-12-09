<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Http\Requests\Employer\RecruitmentTaskIndexRequest;
use App\Http\Requests\Employer\StoreRecruitmentTaskRequest;
use App\Http\Requests\Employer\UpdateRecruitmentTaskRequest;
use App\Support\Recruitment\RecruitmentActivity;
use App\Validation\Recruitment\TaskInput;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class TaskController
{
    public function index(RecruitmentTaskIndexRequest $request): JsonResponse
    {
        $scope = $request->scope();
        $data = $request->validated();
        $results = TaskInput::query($scope)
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

    public function store(StoreRecruitmentTaskRequest $request): JsonResponse
    {
        $scope = $request->scope();

        return DB::transaction(function () use ($scope, $request) {
            $data = TaskInput::resolve($scope, $request->validated());
            $id = DB::table('recruitment_tasks')->insertGetId([
                ...$data, 'company_id' => $scope->company->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'task.created', 'task', $id);

            return response()->json(['data' => TaskInput::query($scope)->find($id)], 201);
        });
    }

    public function update(UpdateRecruitmentTaskRequest $request, int $task): JsonResponse
    {
        $scope = $request->scope();

        return DB::transaction(function () use ($scope, $request, $task) {
            $record = TaskInput::query($scope)->where('id', $task)->lockForUpdate()->first();
            abort_if(! $record, 404);
            $data = TaskInput::resolve($scope, $request->validated(), (array) $record);
            TaskInput::query($scope)->where('id', $task)->update([...$data, 'updated_at' => now()]);
            RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'task.updated', 'task', $task, ['status' => $data['status']]);

            return response()->json(['data' => TaskInput::query($scope)->find($task)]);
        });
    }
}
