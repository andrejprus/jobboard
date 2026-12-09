<?php

namespace App\Http\Controllers\Candidates\Candidate;

use App\Http\Requests\Candidates\CandidateJobsPageRequest;
use App\Http\Requests\Companies\SearchCompaniesRequest;
use App\Http\Requests\SavedSearches\SaveJobSearchRequest;
use App\Http\Requests\Support\PageRequest;
use App\Http\Resources\Jobs\Candidate\DiscoveryJobResource;
use App\Http\Resources\SavedSearches\Candidate\SavedSearchResource;
use App\Queries\Candidates\CandidateDiscovery;
use App\Queries\Companies\CompanyCatalog;
use App\Services\Favorites\FavoriteJobs;
use App\Services\SavedSearches\SavedJobSearches;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DiscoveryController
{
    public function jobs(CandidateJobsPageRequest $request, CandidateDiscovery $discovery): AnonymousResourceCollection
    {
        return DiscoveryJobResource::collection($discovery->jobs($request->user(), $request->safe()->except('page'), $request->location(), $request->pageNumber())->withQueryString());
    }

    public function recommendations(PageRequest $request, CandidateDiscovery $discovery): AnonymousResourceCollection
    {
        return DiscoveryJobResource::collection($discovery->recommendations($request->user(), $request->pageNumber())->withQueryString());
    }

    public function favorites(PageRequest $request, CandidateDiscovery $discovery): AnonymousResourceCollection
    {
        return DiscoveryJobResource::collection($discovery->favorites($request->user(), $request->pageNumber())->withQueryString());
    }

    public function saveFavorite(Request $request, int $id): JsonResponse
    {
        FavoriteJobs::add($request->user(), $id);

        return response()->json(['data' => ['is_favorite' => true]]);
    }

    public function removeFavorite(Request $request, int $id): JsonResponse
    {
        FavoriteJobs::remove($request->user(), $id);

        return response()->json(['data' => ['is_favorite' => false]]);
    }

    public function searches(PageRequest $request, CandidateDiscovery $discovery): AnonymousResourceCollection
    {
        return SavedSearchResource::collection($discovery->searches($request->user(), $request->pageNumber()));
    }

    public function saveSearch(SaveJobSearchRequest $request): JsonResponse
    {
        $saved = SavedJobSearches::save($request->user(), $request->validated());

        return (new SavedSearchResource($saved))->response()->setStatusCode(201);
    }

    public function removeSearch(Request $request, int $id): Response
    {
        SavedJobSearches::remove($request->user(), $id);

        return response()->noContent();
    }

    public function companies(SearchCompaniesRequest $request, CompanyCatalog $catalog): JsonResponse
    {
        $input = $request->validated();

        return response()->json(['data' => $catalog->search($input['search'] ?? null, $input['ids'] ?? [])]);
    }
}
