<?php

namespace App\Http\Resources\Applications\Employer;

use App\Enums\Applications\ApplicationStatus;
use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApplicationEmployerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->created_at->toIso8601String(),
            'candidate' => $this->whenLoaded('user', fn ($user) => $user->only(['id', 'name']), null),
            'job' => $this->whenLoaded('job', fn ($job) => $job->only(['id', 'title', 'slug']), null),
            'stage_key' => $this->stage_key,
            'stage_changed_at' => ApiDate::iso($this->stage_changed_at),
            'status' => $this->withdrawn_at !== null ? ApplicationStatus::Withdrawn->value : $this->recruitmentStatus()->value,
            'assigned_to' => $this->assigned_to,
        ];
    }
}
