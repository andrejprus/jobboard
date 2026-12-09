<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Actions\Recruitment\ManageRecruitmentOffer;
use App\Http\Requests\Employer\RecruitmentOfferActionRequest;
use App\Http\Requests\Employer\SaveRecruitmentOfferRequest;
use App\Http\Resources\Employer\RecruitmentOfferResource;
use App\Models\Recruitment\RecruitmentOffer;
use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use App\Support\Recruitment\ApplicationQuery;
use App\Support\Recruitment\RecruitmentScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class OfferController
{
    public function __construct(private ManageRecruitmentOffer $offers) {}

    public function index(Request $request, CompanyContext $context, int $application): AnonymousResourceCollection
    {
        $scope = new RecruitmentScope($context->require(), $request->user());
        $record = ApplicationQuery::withCases($scope, CompanyAccess::OFFERS_VIEW)->findOrFail($application);
        $offers = ManageRecruitmentOffer::offers($record, $scope->company->id);
        $open = ManageRecruitmentOffer::isOpen($record);
        $canManage = $scope->can(CompanyAccess::OFFERS_MANAGE);

        return RecruitmentOfferResource::collection(
            (clone $offers)->orderByDesc('version')->paginate(10)->withQueryString(),
        )->additional(['meta' => [
            'can_manage' => $canManage,
            'can_approve' => $scope->can(CompanyAccess::OFFERS_APPROVE),
            'application_open' => $open,
            'can_create' => $open && $canManage && ! $offers->whereIn('status', RecruitmentOffer::ACTIVE)
                ->where(fn ($query) => $query->where('status', '!=', 'sent')->orWhere('expires_on', '>=', now()->toDateString()))
                ->exists(),
        ]]);
    }

    public function store(SaveRecruitmentOfferRequest $request, int $application): JsonResponse
    {
        $offer = $this->offers->create($request->scope(), $application, $request->validated());

        return (new RecruitmentOfferResource($offer))->response()->setStatusCode(201);
    }

    public function update(SaveRecruitmentOfferRequest $request, int $application, int $offer): RecruitmentOfferResource
    {
        $fields = $request->safe()->only(['title', 'terms', 'expires_on']);

        return new RecruitmentOfferResource(
            $this->offers->update($request->scope(), $application, $offer, $fields, (int) $request->validated('revision')),
        );
    }

    public function action(RecruitmentOfferActionRequest $request, int $application, int $offer): RecruitmentOfferResource
    {
        return new RecruitmentOfferResource($this->offers->transition(
            $request->scope(), $application, $offer, $request->validated('action'), (int) $request->validated('revision'),
        ));
    }
}
