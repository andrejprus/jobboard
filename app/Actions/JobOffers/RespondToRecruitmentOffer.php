<?php

namespace App\Actions\JobOffers;

use App\Enums\JobOffers\OfferResponse;
use App\Exceptions\ApiProblem;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Users\User;
use App\Queries\JobOffers\RecruitmentOffers;
use App\Services\JobOffers\OfferLifecycle;
use Illuminate\Support\Facades\DB;

final readonly class RespondToRecruitmentOffer
{
    public function __construct(private OfferLifecycle $offers) {}

    public function handle(User $candidate, int $id, int $offerId, OfferResponse $response): RecruitmentOffer
    {
        return DB::transaction(function () use ($candidate, $id, $offerId, $response): RecruitmentOffer {
            $application = RecruitmentOffers::candidateApplication($candidate, $id, lock: true);
            $offer = RecruitmentOffers::forApplication($application, $application->company_id)->whereNotNull('sent_at')->findOrFail($offerId);
            $state = $response === OfferResponse::Accept ? 'accepted' : 'declined';
            if ($offer->status === $state) {
                return $offer;
            }
            OfferLifecycle::assertOpen($application);
            ApiProblem::when($offer->expired(), 409, 'recruitment_offers.expired');
            ApiProblem::unless($offer->status === 'sent' && ($application->public_status ?? $application->status) === 'offer', 409, 'recruitment_offers.invalid_state');

            $offer->responded_at = now();
            $this->offers->changeState($offer, $state, $candidate->id);
            if ($state === 'accepted') {
                $this->offers->publicStatus($offer, $application, $candidate->id, 'offer_accepted');
            } else {
                $this->offers->closePublicOffer($offer, $application, $candidate->id);
            }

            return $offer;
        }, attempts: 3);
    }
}
