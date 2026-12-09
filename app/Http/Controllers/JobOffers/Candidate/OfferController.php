<?php

namespace App\Http\Controllers\JobOffers\Candidate;

use App\Actions\JobOffers\RespondToRecruitmentOffer;
use App\Enums\JobOffers\OfferResponse;
use App\Http\Requests\JobOffers\RespondRecruitmentOfferRequest;
use App\Http\Requests\Support\PageRequest;
use App\Http\Resources\JobOffers\Candidate\RecruitmentOfferResource;
use App\Queries\JobOffers\RecruitmentOffers;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class OfferController
{
    public function index(PageRequest $request, RecruitmentOffers $query, int $application): AnonymousResourceCollection
    {
        ['page' => $page, 'meta' => $meta] = $query->candidatePage($request->user(), $application, $request->pageNumber());

        return RecruitmentOfferResource::collection($page)->additional(['meta' => $meta]);
    }

    public function respond(RespondRecruitmentOfferRequest $request, int $application, int $offer, RespondToRecruitmentOffer $respond): RecruitmentOfferResource
    {
        return new RecruitmentOfferResource(
            $respond->handle($request->user(), $application, $offer, OfferResponse::from($request->validated('response'))),
        );
    }
}
