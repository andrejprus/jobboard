<?php

namespace App\Http\Resources\Companies\Public;

use App\Models\Jobs\JobListing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JobListing */
final class LegacyCompanyJobResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->only(['id', 'title', 'slug', 'location', 'salary_range', 'status']),
            'created_at' => $this->created_at?->toISOString(),
            'category' => $this->whenLoaded('category', fn ($category) => $category->only(['id', 'name', 'slug']), null),
            'job_type' => $this->whenLoaded('jobType', fn ($type) => $type->only(['id', 'name', 'slug']), null),
        ];
    }
}
