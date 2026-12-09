<?php

namespace App\Http\Resources\Candidate;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RecruitmentOfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'version' => $this->resource->version,
            'title' => $this->resource->title,
            'terms' => $this->resource->terms,
            'status' => $this->resource->displayStatus(),
            'expires_on' => $this->resource->expires_on,
            'sent_at' => $this->resource->sent_at?->toIso8601String(),
            'responded_at' => $this->resource->responded_at?->toIso8601String(),
        ];
    }
}
