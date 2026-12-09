<?php

namespace App\Http\Controllers\TalentPools\Employer;

use App\Actions\TalentPools\AddCandidateToTalentPool;
use App\Actions\TalentPools\CreateTalentList;
use App\Actions\TalentPools\RemoveCandidateFromTalentPool;
use App\Data\TalentPools\TalentPoolEntry;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Companies\CompanyPageRequest;
use App\Http\Requests\TalentPools\SaveTalentEntryRequest;
use App\Http\Requests\TalentPools\StoreTalentListRequest;
use App\Http\Resources\TalentPools\TalentEntryResource;
use App\Queries\TalentPools\TalentPoolQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Http\JsonResponse;

final class TalentPoolController
{
    public function lists(CompanyPageRequest $request, CompanyContext $context, TalentPoolQuery $query): JsonResponse
    {
        $lists = $query->lists($context->require($request->user(), $request->companyId(), CompanyAccess::TALENT_MANAGE), $request->pageNumber());

        return response()->json(['data' => $lists->items(), 'meta' => ['current_page' => $lists->currentPage(), 'last_page' => $lists->lastPage()]]);
    }

    public function createList(StoreTalentListRequest $request, CreateTalentList $create): JsonResponse
    {
        $list = $create->handle($request->scope()->company, $request->validated('name'), $request->validated('category'));

        return response()->json(['data' => $list], 201);
    }

    public function entries(CompanyPageRequest $request, CompanyContext $context, TalentPoolQuery $query, int $list): JsonResponse
    {
        $scope = new RecruitmentScope($context->require($request->user(), $request->companyId(), CompanyAccess::TALENT_MANAGE), $request->user());
        $entries = $query->entryPage($scope, $list, $request->pageNumber());

        return response()->json([
            'data' => TalentEntryResource::collection($entries->getCollection())->resolve($request),
            'meta' => ['current_page' => $entries->currentPage(), 'last_page' => $entries->lastPage()],
        ]);
    }

    public function saveEntry(SaveTalentEntryRequest $request, AddCandidateToTalentPool $add, int $list, int $application): JsonResponse
    {
        $entry = $add->handle($request->scope(), $list, $application, TalentPoolEntry::fromValidated($request->validated()));

        return response()->json(['data' => (new TalentEntryResource($entry))->resolve($request)]);
    }

    public function removeEntry(CompanyFilterRequest $request, CompanyContext $context, RemoveCandidateFromTalentPool $remove, int $list, int $application): JsonResponse
    {
        $remove->handle($context->require($request->user(), $request->companyId(), CompanyAccess::TALENT_MANAGE), $list, $application);

        return response()->json(['data' => null]);
    }
}
