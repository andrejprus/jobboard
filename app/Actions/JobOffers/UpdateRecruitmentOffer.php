<?php

namespace App\Actions\JobOffers;

use App\Data\JobOffers\OfferTerms;
use App\Enums\JobOffers\OfferStatus;
use App\Exceptions\ApiProblem;
use App\Models\JobOffers\RecruitmentOffer;
use App\Queries\JobOffers\RecruitmentOffers;
use App\Services\JobOffers\OfferLifecycle;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;

final readonly class UpdateRecruitmentOffer
{
    public function __construct(private OfferLifecycle $offers) {}

    public function handle(RecruitmentScope $scope, int $id, int $offerId, OfferTerms $terms, int $revision): RecruitmentOffer
    {
        return DB::transaction(function () use ($scope, $id, $offerId, $terms, $revision): RecruitmentOffer {
            $application = $this->offers->employerApplication($scope, $id);
            $offer = RecruitmentOffers::forApplication($application, $scope->company->id)->findOrFail($offerId);
            OfferLifecycle::assertOpen($application);
            $this->offers->assertRevision($offer, $revision);
            ApiProblem::unless($offer->status === OfferStatus::Draft, 409, 'recruitment_offers.invalid_state');
            $fields = $this->offers->normalizeTerms($terms);
            if (! isset($fields['terms_document']) && $fields['terms'] !== $offer->terms) {
                $fields['terms_document'] = null;
            }
            $offer->fill($fields)->forceFill(['revision' => $revision + 1])->save();
            $this->offers->audit($offer, $scope->actor->id, 'draft_updated');

            return $offer;
        }, attempts: 3);
    }
}
