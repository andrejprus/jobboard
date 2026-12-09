<?php

namespace App\Http\Resources\Interviews\Employer;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InterviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $job = $this->application->job;

        return [
            ...$this->resource->only(['id', 'application_id', 'timezone', 'format', 'location', 'contact', 'instructions', 'status']),
            'job' => $job->only(['id', 'title']),
            'company' => $job->company->only(['id', 'name']),
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'proposed_at' => $this->proposed_at?->toIso8601String(),
        ];
    }
}
