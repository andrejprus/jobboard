<?php

namespace App\Http\Resources\Applications\Employer;

use App\Services\Applications\ApplicationDocuments;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApplicationEmployerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->created_at->toIso8601String(),
            'candidate' => $this->user->only(['id', 'name']),
            'job' => $this->job->only(['id', 'title', 'slug']),
            'stage_key' => $this->stage_key,
            'stage_changed_at' => $this->stage_changed_at,
            'status' => $this->withdrawn_at !== null ? 'withdrawn' : ($this->public_status ?? $this->status),
            'assigned_to' => $this->assigned_to,
            'cover_letter' => $this->when($this->resource->getAttribute('show_application_details') === true, $this->cover_letter),
            'has_resume' => $this->when($this->resource->getAttribute('show_application_details') === true, ApplicationDocuments::isResumePath((string) $this->resume_path)),
            'answers' => $this->when($this->resource->getAttribute('show_application_details') === true, $this->screening_answers ?? []),
            'closing_reason' => $this->when($this->resource->getAttribute('show_application_details') === true, $this->closing_reason),
        ];
    }
}
