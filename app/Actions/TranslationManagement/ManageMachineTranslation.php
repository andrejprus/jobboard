<?php

namespace App\Actions\TranslationManagement;

use App\Enums\Localization\TranslationPermission;
use App\Enums\TranslationManagement\TranslationTaskItemStatus;
use App\Enums\TranslationManagement\TranslationTaskStatus;
use App\Exceptions\ApiProblem;
use App\Models\TranslationManagement\TranslationTask;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Localization\TranslationAccess;
use App\Services\TranslationManagement\TranslationWrites;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

final readonly class ManageMachineTranslation
{
    public function __construct(private TranslationWrites $writes, private AuditLogger $audit) {}

    /** @return LengthAwarePaginator<int, TranslationTask> */
    public function page(User $actor, ?string $locale, int $page): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize(TranslationPermission::MachineTranslate->value);
        if ($locale !== null) {
            TranslationAccess::assert($actor, $locale);
        }

        return $this->owned($actor)->when($locale, fn (Builder $query) => $query->where('locale', $locale))
            ->latest('id')->paginate(25, page: $page);
    }

    public function task(User $actor, int $id, bool $lock = false): TranslationTask
    {
        Gate::forUser($actor)->authorize(TranslationPermission::MachineTranslate->value);
        $task = $this->owned($actor)->when($lock, fn (Builder $query) => $query->lockForUpdate())->findOrFail($id);
        TranslationAccess::assert($actor, $task->locale);
        foreach (array_unique(array_column($task->items, 'domain')) as $domain) {
            TranslationAccess::assert($actor, $task->locale, $domain);
        }

        return $task;
    }

    public function confirm(User $actor, int $id): TranslationTask
    {
        return $this->change($actor, $id, 'confirmed', static function (TranslationTask $task): void {
            ApiProblem::unless($task->status === TranslationTaskStatus::Preview, 409, 'translations.machine.errors.invalid_state');
            ApiProblem::unless(in_array(TranslationTaskItemStatus::Pending->value, array_column($task->items, 'status'), true),
                422, 'translations.machine.errors.no_candidates');
            $task->status = TranslationTaskStatus::Ready;
        });
    }

    public function pause(User $actor, int $id): TranslationTask
    {
        return $this->change($actor, $id, 'paused', static function (TranslationTask $task): void {
            ApiProblem::unless($task->status->pausable(), 409, 'translations.machine.errors.invalid_state');
            $task->status = TranslationTaskStatus::Paused;
        });
    }

    public function resume(User $actor, int $id): TranslationTask
    {
        return $this->change($actor, $id, 'resumed', static function (TranslationTask $task): void {
            ApiProblem::unless($task->status === TranslationTaskStatus::Paused, 409, 'translations.machine.errors.invalid_state');
            $task->status = $task->lease_token !== null ? TranslationTaskStatus::Processing : self::nextStatus($task);
        });
    }

    public function retry(User $actor, int $id): TranslationTask
    {
        return $this->change($actor, $id, 'retried', static function (TranslationTask $task): void {
            ApiProblem::unless($task->canRetry(), 409, 'translations.machine.errors.invalid_state');
            $task->items = array_map(static fn (array $item): array => TranslationTask::retryable($item)
                ? [...$item, 'status' => TranslationTaskItemStatus::Pending->value, 'code' => null, 'retryable' => false]
                : $item, $task->items);
            $task->status = TranslationTaskStatus::Ready;
        });
    }

    public static function nextStatus(TranslationTask $task): TranslationTaskStatus
    {
        $statuses = array_column($task->items, 'status');
        if (in_array(TranslationTaskItemStatus::Pending->value, $statuses, true)) {
            return TranslationTaskStatus::Ready;
        }

        return in_array(TranslationTaskItemStatus::Failed->value, $statuses, true) ? TranslationTaskStatus::Failed : TranslationTaskStatus::Completed;
    }

    /** @param callable(TranslationTask): void $mutate */
    private function change(User $actor, int $id, string $event, callable $mutate): TranslationTask
    {
        return $this->writes->transaction(function () use ($actor, $id, $event, $mutate): TranslationTask {
            $task = $this->task($actor, $id, lock: true);
            $mutate($task);
            $task->save();
            $this->audit->record('translation_task.'.$event, $task);

            return $task;
        });
    }

    /** @return Builder<TranslationTask> */
    private function owned(User $actor): Builder
    {
        return TranslationTask::query()->where('actor_id', $actor->id);
    }
}
