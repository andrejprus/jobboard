<?php

namespace App\Http\Resources\TranslationManagement;

use App\Enums\TranslationManagement\TranslationTaskItemStatus;
use App\Enums\TranslationManagement\TranslationTaskStatus;
use App\Http\Resources\Support\ApiDate;
use App\Models\TranslationManagement\TranslationTask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property TranslationTask $resource */
final class MachineTranslationTaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $task = $this->resource;
        $counts = array_count_values(array_column($task->items, 'status'));
        $remaining = $counts[TranslationTaskItemStatus::Pending->value] ?? 0;
        $errors = [];
        foreach ($task->items as $item) {
            if ($item['code'] !== null) {
                $errors[] = ['key' => $item['key'], 'code' => $item['code']];
            }
        }

        return [
            'id' => $task->id,
            'locale' => $task->locale,
            'provider' => $task->provider->value,
            'selection' => $task->selection->value,
            'status' => $task->status->value,
            'total' => count($task->items),
            'completed' => $counts[TranslationTaskItemStatus::Completed->value] ?? 0,
            'skipped' => $counts[TranslationTaskItemStatus::Skipped->value] ?? 0,
            'failed' => $counts[TranslationTaskItemStatus::Failed->value] ?? 0,
            'remaining' => $remaining,
            'truncated' => $task->truncated,
            'estimated_characters' => $task->estimated_characters,
            'characters' => $task->characters,
            'uncertain_characters' => $task->uncertain_characters,
            'external' => $task->provider->external(),
            'estimated_cost' => null,
            'errors' => $errors,
            'can_confirm' => $task->status === TranslationTaskStatus::Preview && $remaining > 0,
            'can_process' => $task->canProcess(),
            'can_pause' => $task->status->pausable(),
            'can_resume' => $task->status === TranslationTaskStatus::Paused,
            'can_retry' => $task->canRetry(),
            'created_at' => ApiDate::iso($task->created_at),
            'updated_at' => ApiDate::iso($task->updated_at),
        ];
    }
}
