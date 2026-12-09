<?php

namespace App\Http\Resources\Users\Candidate;

use App\Http\Resources\Applications\Candidate\ApplicationResource;
use App\Http\Resources\CandidateProfiles\Candidate\ProfileEntryResource;
use App\Http\Resources\JobOffers\Candidate\RecruitmentOfferResource;
use App\Http\Resources\Resumes\Candidate\ResumeResource;
use App\Http\Resources\SavedSearches\Candidate\SavedSearchResource;
use App\Models\JobOffers\RecruitmentOffer;
use App\Support\CandidateProfiles\ProfileInput;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AccountExportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource;
        $data['account'] = $data['account']->only(['id', 'name', 'email', 'created_at', 'email_verified_at']);
        $data['profile'] = ProfileInput::profileProjection($data['profile']);
        $data['profile_entries'] = ProfileEntryResource::collection($data['profile_entries'])->resolve($request);
        $data['resumes'] = ResumeResource::collection($data['resumes'])->resolve($request);
        $data['applications'] = ApplicationResource::collection($data['applications'])->resolve($request);
        $data['job_offers'] = $data['job_offers']->map(fn (RecruitmentOffer $offer) => [
            'application_id' => $offer->application_id,
            ...(new RecruitmentOfferResource($offer))->resolve($request),
        ]);
        $data['saved_searches'] = SavedSearchResource::collection($data['saved_searches'])->resolve($request);

        return $data;
    }
}
