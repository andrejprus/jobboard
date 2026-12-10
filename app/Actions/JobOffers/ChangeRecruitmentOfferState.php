<?php

namespace App\Actions\JobOffers;

use App\Enums\Applications\ApplicationStatus;
use App\Enums\JobOffers\OfferAction;
use App\Enums\JobOffers\OfferStatus;
use App\Exceptions\ApiProblem;
use App\Models\JobOffers\RecruitmentOffer;
use App\Queries\JobOffers\RecruitmentOffers;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\JobOffers\OfferLifecycle;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;

final readonly class ChangeRecruitmentOfferState
{
    public function __construct(private OfferLifecycle $offers) {}

    public function handle(RecruitmentScope $scope, int $id, int $offerId, OfferAction $action, int $revision): RecruitmentOffer
    {
        $ability = in_array($action, [OfferAction::Approve, OfferAction::ReturnToDraft], true) ? CompanyAccess::OFFERS_APPROVE : CompanyAccess::OFFERS_MANAGE;

        return DB::transaction(function () use ($scope, $id, $offerId, $action, $revision, $ability): RecruitmentOffer {
            $application = $this->offers->employerApplication($scope, $id, $ability);
            $offer = RecruitmentOffers::forApplication($application, $scope->company->id)->findOrFail($offerId);
            $this->offers->assertRevision($offer, $revision);
            if ($action === OfferAction::Withdraw) {
                ApiProblem::unless($offer->displayStatus()->canTransitionTo(OfferStatus::Withdrawn), 409, 'recruitment_offers.invalid_state');
                $this->offers->changeState($offer, OfferStatus::Withdrawn, $scope->actor->id);
                if ($offer->sent_at) {
                    $this->offers->closePublicOffer($offer, $application, $scope->actor->id);
                    $this->offers->notify($application, OfferStatus::Withdrawn);
                }

                return $offer;
            }

            OfferLifecycle::assertOpen($application);
            [$from, $to] = $action->transition();
            ApiProblem::unless($offer->status === $from, 409, 'recruitment_offers.invalid_state');
            if ($action === OfferAction::Send) {
                ApiProblem::when($offer->expired(), 409, 'recruitment_offers.expired');
                $offer->sent_at = now();
            }
            $this->offers->changeState($offer, $to, $scope->actor->id);
            if ($action === OfferAction::Send) {
                $this->offers->publicStatus($offer, $application, $scope->actor->id, ApplicationStatus::Offer);
                $this->offers->notify($application, OfferStatus::Sent);
            }

            return $offer;
        }, attempts: 3);
    }
}
