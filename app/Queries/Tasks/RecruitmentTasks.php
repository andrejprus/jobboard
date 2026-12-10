<?php

namespace App\Queries\Tasks;

use App\Enums\Tasks\TaskStatus;
use App\Rules\Tasks\TaskInput;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class RecruitmentTasks
{
    public function overdue(RecruitmentScope $scope): int
    {
        return TaskInput::query($scope)->where('status', '!=', TaskStatus::Done)->where('due_at', '<', now())->count();
    }

    public function ids(RecruitmentScope $scope): Builder
    {
        return TaskInput::query($scope)->select('recruitment_tasks.id');
    }

    /** @return LengthAwarePaginator<int, \stdClass> */
    public function page(RecruitmentScope $scope, ?TaskStatus $status, ?int $assignee, int $page): LengthAwarePaginator
    {
        return TaskInput::query($scope)
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($assignee !== null, fn (Builder $query) => $query->where('assigned_to', $assignee))
            ->orderByRaw('CASE WHEN status = ? THEN 1 ELSE 0 END', [TaskStatus::Done])
            ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_at')->latest('id')->paginate(30, page: $page);
    }
}
