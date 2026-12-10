<?php

namespace App\Http\Resources\Interviews;

use App\Enums\Interviews\InterviewFormat;
use App\Enums\Interviews\InterviewType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InterviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $interview = $this->resource;
        $application = $interview->relationLoaded('application') ? $interview->application : null;
        $job = $application?->relationLoaded('job') ? $application->job : null;

        return [
            ...$interview->only(['id', 'application_id', 'timezone', 'location', 'contact', 'instructions']),
            'title' => $interview->title ?? $job?->title,
            'description' => $interview->description,
            'candidate_message' => $interview->candidate_message,
            'interview_type' => InterviewType::forFormat($interview->format)->value,
            'meeting_url' => $interview->format === InterviewFormat::Remote ? $interview->location : null,
            'format' => $interview->format->value,
            'status' => $interview->status->value,
            'instructions_document' => $this->whenNotNull($interview->instructions_document),
            'job' => $job?->only(['id', 'title']),
            'company' => $job?->relationLoaded('company') ? $job->company?->only(['id', 'name']) : null,
            'starts_at' => $interview->starts_at->toIso8601String(),
            'ends_at' => $interview->ends_at->toIso8601String(),
            'proposed_at' => $interview->proposed_at?->toIso8601String(),
        ];
    }
}
