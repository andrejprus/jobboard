<?php

namespace App\Http\Resources\Jobs\Admin;

use App\Models\Jobs\JobListing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JobListing */
final class JobAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'company_id' => $this->company_id,
            'company' => $this->whenLoaded('company', fn ($company) => $company->name, null),
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn ($category) => $category->name, null),
            'employment_type' => $this->whenLoaded('jobType', fn ($type) => $type->name, null),
            'country' => $this->country,
            'city' => $this->city,
            'location' => $this->location,
            'salary_range' => $this->salary_range,
            'currency' => $this->currency,
            'published_at' => ($this->published_at ?? $this->created_at)?->toISOString(),
            'expires_at' => $this->expires_at?->toISOString(),
            'status' => $this->lifecycleStatus()->value,
            'moderation_status' => $this->moderation_status?->value,
            'moderation_note' => $this->moderation_note,
            'views_count' => (int) $this->views_count,
            'applications_count' => $this->whenCounted('applications', fn ($count) => (int) $count),
            'reports_count' => $this->whenCounted('reports', fn ($count) => (int) $count),
        ];
    }
}
