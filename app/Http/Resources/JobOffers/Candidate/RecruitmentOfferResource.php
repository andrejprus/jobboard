<?php

namespace App\Http\Resources\JobOffers\Candidate;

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
            'terms_document' => $this->resource->terms_document,
            'status' => $this->resource->display_status->value,
            'expires_on' => $this->resource->expires_on,
            'sent_at' => $this->resource->sent_at?->toIso8601String(),
            'responded_at' => $this->resource->responded_at?->toIso8601String(),
        ];
    }
}
