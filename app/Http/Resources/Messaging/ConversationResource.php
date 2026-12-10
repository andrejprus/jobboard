<?php

namespace App\Http\Resources\Messaging;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->only(['id', 'employer_id', 'seeker_id', 'company_id', 'job_listing_id', 'created_at', 'updated_at']),
            'employer' => $this->whenLoaded('employer', fn ($person) => $person->only(['id', 'name'])),
            'seeker' => $this->whenLoaded('seeker', fn ($person) => $person->only(['id', 'name'])),
            'job_listing' => $this->whenLoaded('jobListing', fn ($job) => $job->only(['id', 'title', 'slug']), null),
        ];
    }
}
