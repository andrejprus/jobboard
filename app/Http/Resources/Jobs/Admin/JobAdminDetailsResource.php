<?php

namespace App\Http\Resources\Jobs\Admin;

use App\Models\Jobs\JobListing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JobListing */
final class JobAdminDetailsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...(new JobAdminResource($this->resource))->resolve($request),
            'job_type_id' => $this->job_type_id,
            'description' => $this->description,
            'form' => $this->whenNotNull($this->resource->getAttribute('editorForm')),
            'skills' => $this->whenLoaded('skills', static fn ($skills) => $skills->map->only(['id', 'name'])),
            'description_document' => $this->whenLoaded('jobFormDetails', fn ($details) => $details->publicProjection($this->description)['description'] ?? null, null),
            'history' => $this->resource->getAttribute('adminHistory'),
        ];
    }
}
