<?php

namespace App\Queries\Tasks;

use App\Enums\Tasks\TaskStatus;
use App\Models\Tasks\RecruitmentTask;
use App\Models\Users\User;
use App\Rules\Tasks\TaskInput;
use App\Services\Avatars\AvatarUrls;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class RecruitmentTasks
{
    public function overdue(RecruitmentScope $scope): int
    {
        return TaskInput::query($scope)->where('status', '!=', TaskStatus::Done)->where('due_at', '<', now())->count();
    }

    /** @return Builder<RecruitmentTask> */
    public function ids(RecruitmentScope $scope): Builder
    {
        return TaskInput::query($scope)->select((new RecruitmentTask)->qualifyColumn('id'));
    }

    /** @return LengthAwarePaginator<int, RecruitmentTask> */
    public function page(RecruitmentScope $scope, ?TaskStatus $status, ?int $assignee, int $page): LengthAwarePaginator
    {
        $tasks = TaskInput::query($scope)
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($assignee !== null, fn (Builder $query) => $query->where('assigned_to', $assignee))
            ->withExists([
                'ownTask as completed' => fn (Builder $task) => $task->where('status', TaskStatus::Done),
                'ownTask as dated' => fn (Builder $task) => $task->whereNotNull('due_at'),
            ])
            ->orderBy('completed')->orderByDesc('dated')
            ->orderBy('due_at')->latest('id')->paginate(30, page: $page);
        $people = User::query()->whereKey($tasks->getCollection()->pluck('assigned_to')->filter()->unique()->all())
            ->get(explode(',', AvatarUrls::CONTACT_COLUMNS))->keyBy('id');

        return $tasks->through(static function (RecruitmentTask $task) use ($people): RecruitmentTask {
            $person = $people->get($task->assigned_to);

            return $task->setAttribute('assignee', $person ? AvatarUrls::identity($person) : null);
        });
    }
}
