<?php

namespace App\Actions\JobOffers;

use App\Data\JobOffers\OfferTerms;
use App\Exceptions\ApiProblem;
use App\Models\JobOffers\RecruitmentOffer;
use App\Queries\JobOffers\RecruitmentOffers;
use App\Services\JobOffers\OfferLifecycle;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final readonly class CreateRecruitmentOffer
{
    public function __construct(private OfferLifecycle $offers) {}

    public function handle(RecruitmentScope $scope, int $id, OfferTerms $terms): RecruitmentOffer
    {
        try {
            return DB::transaction(function () use ($scope, $id, $terms): RecruitmentOffer {
                $application = $this->offers->employerApplication($scope, $id);
                OfferLifecycle::assertOpen($application);
                $fields = $this->offers->normalizeTerms($terms);
                $offers = RecruitmentOffers::forApplication($application, $scope->company->id);
                $current = (clone $offers)->whereIn('status', RecruitmentOffer::ACTIVE)->first();
                if ($current) {
                    ApiProblem::unless($current->status === 'sent' && $current->expired(), 409, 'recruitment_offers.active_offer');
                    $this->offers->changeState($current, 'expired', $scope->actor->id);
                    $this->offers->closePublicOffer($current, $application, $scope->actor->id);
                }

                $offer = new RecruitmentOffer($fields);
                $offer->forceFill([
                    'application_id' => $application->id,
                    'company_id' => $scope->company->id,
                    'version' => ((int) $offers->max('version')) + 1,
                    'revision' => 1,
                    'status' => 'draft',
                ])->save();
                $this->offers->audit($offer, $scope->actor->id, 'draft_created');

                return $offer;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ApiProblem::translated(409, 'recruitment_offers.active_offer');
        }
    }
}
