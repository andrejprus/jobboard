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
use App\Http\Resources\Support\CompactPageCollection;
use App\Http\Resources\Support\EmptyDataResource;
use App\Http\Resources\TalentPools\TalentEntryResource;
use App\Http\Resources\TalentPools\TalentListResource;
use App\Queries\TalentPools\TalentPoolQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Http\JsonResponse;

final class TalentPoolController
{
    public function lists(CompanyPageRequest $request, CompanyContext $context, TalentPoolQuery $query): CompactPageCollection
    {
        $lists = $query->lists($context->require($request->user(), $request->companyId(), CompanyAccess::TALENT_MANAGE), $request->pageNumber());

        return new CompactPageCollection($lists, TalentListResource::class, includeTotal: false);
    }

    public function createList(StoreTalentListRequest $request, CreateTalentList $create): JsonResponse
    {
        $list = $create->handle($request->scope()->company, $request->validated('name'), $request->validated('category'));

        return ($list === null ? new EmptyDataResource : new TalentListResource($list))->response()->setStatusCode(201);
    }

    public function entries(CompanyPageRequest $request, CompanyContext $context, TalentPoolQuery $query, int $list): JsonResponse
    {
        $scope = new RecruitmentScope($context->require($request->user(), $request->companyId(), CompanyAccess::TALENT_MANAGE), $request->user());
        $entries = $query->entryPage($scope, $list, $request->pageNumber());

        return (new CompactPageCollection($entries, TalentEntryResource::class, includeTotal: false))->response()
            ->header('Cache-Control', 'private, no-store');
    }

    public function saveEntry(SaveTalentEntryRequest $request, AddCandidateToTalentPool $add, int $list, int $application): TalentEntryResource
    {
        $entry = $add->handle($request->scope(), $list, $application, TalentPoolEntry::fromValidated($request->validated()));

        return new TalentEntryResource($entry);
    }

    public function removeEntry(CompanyFilterRequest $request, CompanyContext $context, RemoveCandidateFromTalentPool $remove, int $list, int $application): EmptyDataResource
    {
        $remove->handle($context->require($request->user(), $request->companyId(), CompanyAccess::TALENT_MANAGE), $list, $application);

        return new EmptyDataResource;
    }
}
