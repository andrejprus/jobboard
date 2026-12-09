<?php

namespace App\Http\Resources\Employer;

use App\Http\Resources\Candidate\RecruitmentOfferResource as CandidateOffer;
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
