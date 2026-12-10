<?php

namespace App\Http\Resources\Jobs;

use Illuminate\Http\Request;

class JobEmployerResource extends JobPublicResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'lifecycle' => $this->lifecycleStatus()->value,
            'moderation_status' => $this->moderation_status?->value,
            'published_at' => $this->published_at?->toIso8601String() ?? $this->created_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'matching_requirements' => $this->matching_requirements ?? (object) [],
            'views_count' => (int) $this->views_count,
            'applications_count' => $this->whenCounted('applications'),
            'actions' => $this->whenNotNull($this->getAttribute('management_actions')),
            'history' => JobHistoryResource::collection($this->whenLoaded('jobHistory')),
        ];
    }
}
