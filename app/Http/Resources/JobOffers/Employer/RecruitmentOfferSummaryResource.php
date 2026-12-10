<?php

namespace App\Http\Resources\JobOffers\Employer;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class RecruitmentOfferSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'application_id' => $this->application_id,
            'title' => $this->title,
            'status' => $this->display_status->value,
            'candidate' => $this->whenLoaded('application', fn ($application) => $application->user?->name),
            'job' => $this->whenLoaded('application', fn ($application) => $application->job?->title),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
