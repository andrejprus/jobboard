<?php

namespace App\Http\Resources\JobOffers\Candidate;

use App\Models\JobOffers\RecruitmentOffer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RecruitmentOffer
 *
 * @property-read string $job
 * @property-read string $company
 */
final class OfferSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'application_id' => $this->application_id,
            'title' => $this->title,
            'status' => $this->displayStatus()->value,
            'expires_on' => $this->expires_on,
            'sent_at' => $this->sent_at->toIso8601String(),
            'job' => $this->job,
            'company' => $this->company,
        ];
    }
}
