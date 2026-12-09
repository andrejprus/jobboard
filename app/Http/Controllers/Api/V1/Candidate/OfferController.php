<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Actions\Recruitment\ManageRecruitmentOffer;
use App\Http\Requests\Candidate\RespondRecruitmentOfferRequest;
use App\Http\Resources\Candidate\RecruitmentOfferResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class OfferController
{
    public function __construct(private ManageRecruitmentOffer $offers) {}

    public function index(Request $request, int $application): AnonymousResourceCollection
    {
        $record = ManageRecruitmentOffer::candidateApplication($request->user(), $application);

        return RecruitmentOfferResource::collection(
            ManageRecruitmentOffer::offers($record, $record->company_id)->whereNotNull('sent_at')
                ->orderByDesc('version')->paginate(10),
        )->additional(['meta' => ['can_respond' => ManageRecruitmentOffer::isOpen($record)
            && ($record->public_status ?? $record->status) === 'offer']]);
    }

    public function respond(RespondRecruitmentOfferRequest $request, int $application, int $offer): RecruitmentOfferResource
    {
        return new RecruitmentOfferResource(
            $this->offers->respond($request->user(), $application, $offer, $request->validated('response')),
        );
    }
}
