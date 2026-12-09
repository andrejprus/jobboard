<?php

namespace App\Http\Controllers\Tasks\Employer;

use App\Actions\Tasks\ManageRecruitmentTask;
use App\Http\Requests\Tasks\RecruitmentTaskIndexRequest;
use App\Http\Requests\Tasks\StoreRecruitmentTaskRequest;
use App\Http\Requests\Tasks\UpdateRecruitmentTaskRequest;
use App\Queries\Tasks\RecruitmentTasks;
use Illuminate\Http\JsonResponse;

final class TaskController
{
    public function index(RecruitmentTaskIndexRequest $request, RecruitmentTasks $tasks): JsonResponse
    {
        $results = $tasks->page($request->scope(), $request->validated());

        return response()->json(['data' => $results->items(), 'meta' => [
            'current_page' => $results->currentPage(),
            'last_page' => $results->lastPage(),
            'total' => $results->total(),
        ]]);
    }

    public function store(StoreRecruitmentTaskRequest $request, ManageRecruitmentTask $tasks): JsonResponse
    {
        return response()->json(['data' => $tasks->create($request->scope(), $request->validated())], 201);
    }

    public function update(UpdateRecruitmentTaskRequest $request, ManageRecruitmentTask $tasks, int $task): JsonResponse
    {
        return response()->json(['data' => $tasks->update($request->scope(), $task, $request->validated())]);
    }
}
