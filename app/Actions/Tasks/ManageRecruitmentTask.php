<?php

namespace App\Actions\Tasks;

use App\Rules\Tasks\TaskInput;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;

final class ManageRecruitmentTask
{
    public function create(RecruitmentScope $scope, array $data): ?object
    {
        return DB::transaction(function () use ($scope, $data) {
            $resolved = TaskInput::resolve($scope, $data);
            $id = DB::table('recruitment_tasks')->insertGetId([
                ...$resolved, 'company_id' => $scope->company->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'task.created', 'task', $id);

            return TaskInput::query($scope)->find($id);
        });
    }

    public function update(RecruitmentScope $scope, int $task, array $data): ?object
    {
        return DB::transaction(function () use ($scope, $task, $data) {
            $record = TaskInput::query($scope)->where('id', $task)->lockForUpdate()->first();
            abort_if(! $record, 404);
            $resolved = TaskInput::resolve($scope, $data, (array) $record);
            TaskInput::query($scope)->where('id', $task)->update([...$resolved, 'updated_at' => now()]);
            RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'task.updated', 'task', $task, ['status' => $resolved['status']]);

            return TaskInput::query($scope)->find($task);
        });
    }
}
