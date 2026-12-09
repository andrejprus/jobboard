<?php

namespace App\Http\Resources\Jobs;

use Illuminate\Http\Request;

class JobEmployerResource extends JobResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'lifecycle' => match (true) {
                $this->archived_at !== null => 'archived',
                $this->is_draft => 'draft',
                $this->paused_at !== null => 'paused',
                $this->status === 'closed' => 'closed',
                $this->expires_at?->isPast() === true => 'expired',
                default => 'active',
            },
            'moderation_status' => $this->moderation_status,
            'published_at' => $this->published_at?->toIso8601String() ?? $this->created_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'matching_requirements' => $this->matching_requirements ?? (object) [],
            'views_count' => (int) $this->views_count,
            'applications_count' => $this->whenCounted('applications'),
            'history' => $this->whenLoaded('jobHistory', fn () => $this->jobHistory),
        ];
    }
}
