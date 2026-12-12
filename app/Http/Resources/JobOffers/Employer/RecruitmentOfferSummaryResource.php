<?php

namespace App\Http\Resources\JobOffers\Employer;

use App\Models\JobOffers\RecruitmentOffer;
use App\Services\Avatars\AvatarUrls;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RecruitmentOffer */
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
            'candidate_avatar_url' => $this->when($this->avatar_visible && $this->resource->relationLoaded('application'),
                fn () => AvatarUrls::companyCandidate($this->application->user_id, $this->company_id)),
            'job' => $this->whenLoaded('application', fn ($application) => $application->job?->title),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
