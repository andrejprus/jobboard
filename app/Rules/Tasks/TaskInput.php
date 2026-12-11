<?php

namespace App\Rules\Tasks;

use App\Enums\Tasks\TaskPriority;
use App\Enums\Tasks\TaskStatus;
use App\Models\Applications\Application;
use App\Models\Tasks\RecruitmentTask;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\FluentRule;

final class TaskInput
{
    private const array FIELDS = ['title', 'description', 'priority', 'status', 'due_at', 'job_id', 'application_id', 'assigned_to'];

    private const int DESCRIPTION_LIMIT = 4000;

    public static function rules(bool $partial): array
    {
        $title = FluentRule::string()->required()->max(150);
        $priority = FluentRule::enum(TaskPriority::class)->required();
        $status = FluentRule::enum(TaskStatus::class)->required();

        return [
            'title' => $partial ? $title->sometimes() : $title,
            'description' => FluentRule::string()->nullable()->max(self::DESCRIPTION_LIMIT),
            'description_document' => FluentRule::array(['type', 'content'])->nullable(),
            'priority' => $partial ? $priority->sometimes() : $priority,
            'status' => $partial ? $status->sometimes() : $status,
            'due_at' => FluentRule::date()->nullable(),
            'job_id' => FluentRule::integer()->nullable()->min(1),
            'application_id' => FluentRule::integer()->nullable()->min(1),
            'assigned_to' => FluentRule::integer()->nullable()->min(1),
        ];
    }

    /** @return Builder<RecruitmentTask> */
    public static function query(RecruitmentScope $scope): Builder
    {
        return RecruitmentTask::query()->where('company_id', $scope->company->id)
            ->when(CompanyAccess::isAssignedOnly($scope->actor, $scope->company),
                fn (Builder $query) => $query->whereIn('job_id', $scope->jobs(CompanyAccess::TASKS_MANAGE)->select('id')));
    }

    /**
     * Resolve scoped references immediately before a task is written.
     *
     * @param  array<string, mixed>  $changes
     * @param  array<string, mixed>  $original
     * @return array<string, mixed>
     */
    public static function resolve(RecruitmentScope $scope, array $changes, array $original = []): array
    {
        $changes = RichTextDocument::withPlainFields($changes, ['description' => self::DESCRIPTION_LIMIT]);
        if (isset($changes['description_document'])) {
            $changes['description_document'] = json_encode($changes['description_document'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        $data = ['priority' => TaskPriority::Normal->value, 'status' => TaskStatus::Open->value, ...Arr::only($original, self::FIELDS), ...$changes];
        $job = $data['job_id'] ?? null;

        if (isset($data['application_id'])) {
            $applicationJob = $scope->applications(CompanyAccess::TASKS_MANAGE)
                ->whereKey($data['application_id'])->value((new Application)->qualifyColumn('job_id'));
            if ($applicationJob === null || ($job !== null && (int) $job !== (int) $applicationJob)) {
                throw ValidationException::withMessages(['application_id' => __('recruitment_validation.task.application_job')]);
            }

            // The application scope already restricts its job to the same company and assignments.
            $data['job_id'] = $job = $applicationJob;
        } elseif ($job !== null && ! $scope->jobs(CompanyAccess::TASKS_MANAGE)->whereKey($job)->exists()) {
            throw ValidationException::withMessages(['job_id' => __('recruitment_validation.task.unavailable_job')]);
        }

        if ($job === null && CompanyAccess::isAssignedOnly($scope->actor, $scope->company)) {
            throw ValidationException::withMessages(['job_id' => __('recruitment_validation.task.assigned_job')]);
        }

        if (isset($data['assigned_to'])) {
            $member = User::find($data['assigned_to']);
            if (! $member || ! CompanyAccess::allows($member, $scope->company, CompanyAccess::TASKS_MANAGE, $job === null ? null : (int) $job)) {
                throw ValidationException::withMessages(['assigned_to' => __('recruitment_validation.task.assignee')]);
            }
        }

        $data['due_at'] = isset($data['due_at']) ? Carbon::parse($data['due_at'])->utc() : null;

        return $data;
    }
}
