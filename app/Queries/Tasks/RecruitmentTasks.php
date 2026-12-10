<?php

namespace App\Queries\Tasks;

use App\Rules\Tasks\TaskInput;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class RecruitmentTasks
{
    public function overdue(RecruitmentScope $scope): int
    {
        return TaskInput::query($scope)->where('status', '!=', 'done')->where('due_at', '<', now())->count();
    }

    public function ids(RecruitmentScope $scope): Builder
    {
        return TaskInput::query($scope)->select('recruitment_tasks.id');
    }

    /** @return LengthAwarePaginator<int, \stdClass> */
    public function page(RecruitmentScope $scope, array $data): LengthAwarePaginator
    {
        return TaskInput::query($scope)
            ->when(isset($data['status']), fn (Builder $query) => $query->where('status', $data['status']))
            ->when(isset($data['assigned_to']), fn (Builder $query) => $query->where('assigned_to', $data['assigned_to']))
            ->orderByRaw("CASE WHEN status = 'done' THEN 1 ELSE 0 END")
            ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_at')->latest('id')->paginate(30, page: (int) ($data['page'] ?? 1));
    }
}
