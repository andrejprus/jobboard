<?php

namespace App\Http\Controllers\JobOffers\Employer;

use App\Actions\JobOffers\ChangeRecruitmentOfferState;
use App\Actions\JobOffers\CreateRecruitmentOffer;
use App\Actions\JobOffers\UpdateRecruitmentOffer;
use App\Data\JobOffers\OfferTerms;
use App\Enums\JobOffers\OfferAction;
use App\Http\Requests\Companies\CompanyPageRequest;
use App\Http\Requests\JobOffers\RecruitmentOfferActionRequest;
use App\Http\Requests\JobOffers\StoreRecruitmentOfferRequest;
use App\Http\Requests\JobOffers\UpdateRecruitmentOfferRequest;
use App\Http\Resources\JobOffers\Employer\RecruitmentOfferResource;
use App\Http\Resources\JobOffers\Employer\RecruitmentOfferSummaryResource;
use App\Queries\JobOffers\RecruitmentOffers;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class OfferController
{
    public function company(CompanyPageRequest $request, CompanyContext $context, RecruitmentOffers $query): JsonResponse
    {
        $actor = $request->user();
        $scope = new RecruitmentScope($context->require($actor, $request->companyId(), CompanyAccess::APPLICATIONS_VIEW), $actor);

        return RecruitmentOfferSummaryResource::collection($query->companyPage($scope, $request->pageNumber())->withQueryString())
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function index(CompanyPageRequest $request, CompanyContext $context, RecruitmentOffers $query, int $application): AnonymousResourceCollection
    {
        $scope = new RecruitmentScope($context->require($request->user(), $request->companyId()), $request->user());
        ['page' => $page, 'meta' => $meta] = $query->employerPage($scope, $application, $request->pageNumber());

        return RecruitmentOfferResource::collection($page->withQueryString())->additional(['meta' => $meta]);
    }

    public function store(StoreRecruitmentOfferRequest $request, int $application, CreateRecruitmentOffer $create): JsonResponse
    {
        $offer = $create->handle($request->scope(), $application, OfferTerms::fromValidated($request->validated()));

        return (new RecruitmentOfferResource(RecruitmentOffers::prepareForDisplay($offer)))->response()->setStatusCode(201);
    }

    public function update(UpdateRecruitmentOfferRequest $request, int $application, int $offer, UpdateRecruitmentOffer $update): RecruitmentOfferResource
    {
        $fields = $request->safe()->only(['title', 'terms', 'terms_document', 'expires_on']);
        $record = $update->handle($request->scope(), $application, $offer, OfferTerms::fromValidated($fields), (int) $request->validated('revision'));

        return new RecruitmentOfferResource(RecruitmentOffers::prepareForDisplay($record));
    }

    public function action(RecruitmentOfferActionRequest $request, int $application, int $offer, ChangeRecruitmentOfferState $change): RecruitmentOfferResource
    {
        $record = $change->handle(
            $request->scope(), $application, $offer, OfferAction::from($request->validated('action')), (int) $request->validated('revision'),
        );

        return new RecruitmentOfferResource(RecruitmentOffers::prepareForDisplay($record));
    }
}
