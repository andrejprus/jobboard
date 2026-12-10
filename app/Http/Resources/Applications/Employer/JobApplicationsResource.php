<?php

namespace App\Http\Resources\Applications\Employer;

use App\Http\Resources\Applications\ApplicationSummaryResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class JobApplicationsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->only(['id', 'title', 'slug', 'status', 'moderation_status', 'company_id', 'created_at']),
            'applications' => $this->whenLoaded('applications', fn ($applications) => ApplicationSummaryResource::collection($applications)),
            'applications_count' => $this->when($this->resource->applications_count > 50, $this->resource->applications_count),
            'applications_url' => $this->when($this->resource->applications_count > 50, fn () => route('audience.employer.applications.index', [
                'job_id' => $this->resource->id, 'company_id' => $this->resource->company_id,
            ], absolute: false)),
        ];
    }
}
