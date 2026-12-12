<?php

namespace App\Http\Resources\Applications;

use App\Models\Applications\Application;
use App\Enums\Applications\ApplicationStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Application */
class ApplicationSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'job_id' => $this->job_id,
            'user_id' => $this->user_id,
            'cover_letter' => $this->cover_letter,
            'answers' => $this->screening_answers ?? [],
            'status' => $this->withdrawn_at ? ApplicationStatus::Withdrawn->value : $this->status->value,
            'created_at' => $this->created_at?->toIso8601String(),
            'resume_version_id' => $this->resume_version_id,
            'job' => $this->whenLoaded('job', fn ($job) => [
                ...$job->only(['id', 'title', 'slug', 'location', 'status']),
                'company' => $job->relationLoaded('company') ? $job->company?->only(['id', 'name', 'slug']) : null,
            ]),
            'user' => $this->whenLoaded('user', fn ($user) => $user->only(['id', 'name'])),
        ];
    }
}
