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
            'applications' => ApplicationSummaryResource::collection($this->resource->applications),
        ];
    }
}
