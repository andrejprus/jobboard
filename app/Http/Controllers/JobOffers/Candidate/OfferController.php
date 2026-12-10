<?php

namespace App\Http\Controllers\JobOffers\Candidate;

use App\Actions\JobOffers\RespondToRecruitmentOffer;
use App\Enums\JobOffers\OfferResponse;
use App\Http\Requests\JobOffers\CandidateOfferListRequest;
use App\Http\Requests\JobOffers\RespondRecruitmentOfferRequest;
use App\Http\Resources\JobOffers\Candidate\OfferSummaryResource;
use App\Http\Resources\JobOffers\Candidate\RecruitmentOfferResource;
use App\Queries\JobOffers\RecruitmentOffers;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class OfferController
{
    public function summaries(CandidateOfferListRequest $request, RecruitmentOffers $query): AnonymousResourceCollection
    {
        $page = $query->candidateInbox($request->user(), $request->offerId(), $request->pageNumber());

        return OfferSummaryResource::collection($page);
    }

    public function index(CandidateOfferListRequest $request, RecruitmentOffers $query, int $application): AnonymousResourceCollection
    {
        ['page' => $page, 'meta' => $meta] = $query->candidatePage($request->user(), $application, $request->pageNumber(), $request->offerId());

        return RecruitmentOfferResource::collection($page)->additional(['meta' => $meta]);
    }

    public function respond(RespondRecruitmentOfferRequest $request, int $application, int $offer, RespondToRecruitmentOffer $respond): RecruitmentOfferResource
    {
        $record = $respond->handle($request->user(), $application, $offer, OfferResponse::from($request->validated('response')));

        return new RecruitmentOfferResource(RecruitmentOffers::prepareForDisplay($record));
    }
}
