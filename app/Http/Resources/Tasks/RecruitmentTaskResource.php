<?php

namespace App\Http\Resources\Tasks;

use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class RecruitmentTaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $task = $this->resource;

        return [
            'id' => $task->id,
            'company_id' => $task->company_id,
            'job_id' => $task->job_id,
            'application_id' => $task->application_id,
            'assigned_to' => $task->assigned_to,
            'assignee' => $this->whenNotNull($task->assignee ?? null),
            'title' => $task->title,
            'description' => $task->description,
            'description_document' => $this->when($task->description_document !== null,
                fn () => json_decode($task->description_document, true, flags: JSON_THROW_ON_ERROR)),
            'priority' => $task->priority,
            'status' => $task->status,
            'due_at' => ApiDate::iso($task->due_at),
            'created_at' => ApiDate::iso($task->created_at),
            'updated_at' => ApiDate::iso($task->updated_at),
        ];
    }
}
