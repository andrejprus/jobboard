<?php

namespace App\Http\Controllers\Tasks\Employer;

use App\Actions\Tasks\ManageRecruitmentTask;
use App\Enums\Tasks\TaskStatus;
use App\Http\Requests\Tasks\RecruitmentTaskIndexRequest;
use App\Http\Requests\Tasks\StoreRecruitmentTaskRequest;
use App\Http\Requests\Tasks\UpdateRecruitmentTaskRequest;
use App\Http\Resources\Support\CompactPageCollection;
use App\Http\Resources\Support\EmptyDataResource;
use App\Http\Resources\Tasks\RecruitmentTaskResource;
use App\Queries\Tasks\RecruitmentTasks;
use Illuminate\Http\JsonResponse;

final class TaskController
{
    public function index(RecruitmentTaskIndexRequest $request, RecruitmentTasks $tasks): CompactPageCollection
    {
        $filters = $request->validated();
        $status = isset($filters['status']) ? TaskStatus::from($filters['status']) : null;

        return new CompactPageCollection($tasks->page($request->scope(), $status, $filters['assigned_to'] ?? null, (int) ($filters['page'] ?? 1)), RecruitmentTaskResource::class);
    }

    public function store(StoreRecruitmentTaskRequest $request, ManageRecruitmentTask $tasks): JsonResponse
    {
        $task = $tasks->create($request->scope(), $request->validated());

        return ($task === null ? new EmptyDataResource : new RecruitmentTaskResource($task))->response()->setStatusCode(201);
    }

    public function update(UpdateRecruitmentTaskRequest $request, ManageRecruitmentTask $tasks, int $task): RecruitmentTaskResource|EmptyDataResource
    {
        $record = $tasks->update($request->scope(), $task, $request->validated());

        return $record === null ? new EmptyDataResource : new RecruitmentTaskResource($record);
    }
}
