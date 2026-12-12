<?php

namespace App\Http\Resources\Applications\Admin;

use App\Models\Applications\Application;
use App\Enums\Applications\ApplicationStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Application */
final class ApplicationAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'candidate_id' => $this->user_id,
            'job_id' => $this->job_id,
            'job' => $this->whenLoaded('job', fn ($job) => $job->title, null),
            'company' => $this->whenLoaded('job', fn ($job) => $job->relationLoaded('company') ? $job->company?->name : null, null),
            'status' => $this->withdrawn_at !== null ? ApplicationStatus::Withdrawn->value : $this->recruitmentStatus()->value,
            'has_resume' => $this->api_has_resume,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
