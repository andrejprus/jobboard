<?php

namespace App\Http\Resources\JobOffers\Employer;

use App\Http\Resources\JobOffers\Candidate\RecruitmentOfferResource as CandidateOffer;
use Illuminate\Http\Request;

final class RecruitmentOfferResource extends CandidateOffer
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'revision' => $this->resource->revision,
        ];
    }
}
