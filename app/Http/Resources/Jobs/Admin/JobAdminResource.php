<?php

namespace App\Http\Resources\Jobs\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class JobAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $state = match (true) {
            $this->archived_at !== null => 'archived',
            $this->is_draft => 'draft',
            $this->paused_at !== null => 'paused',
            $this->status === 'closed' => 'closed',
            $this->expires_at !== null && now()->greaterThanOrEqualTo($this->expires_at) => 'expired',
            default => 'active',
        };

        return [
            'id' => $this->id,
            'title' => $this->title,
            'company_id' => $this->company_id,
            'company' => $this->company?->name,
            'category_id' => $this->category_id,
            'category' => $this->category?->name,
            'employment_type' => $this->jobType?->name,
            'country' => $this->country,
            'city' => $this->city,
            'location' => $this->location,
            'salary_range' => $this->salary_range,
            'currency' => $this->currency,
            'published_at' => ($this->published_at ?? $this->created_at)?->toISOString(),
            'expires_at' => $this->expires_at?->toISOString(),
            'status' => $state,
            'moderation_status' => $this->moderation_status,
            'moderation_note' => $this->moderation_note,
            'views_count' => (int) $this->views_count,
            'applications_count' => (int) $this->applications_count,
            'reports_count' => (int) $this->reports_count,
        ];
    }
}
