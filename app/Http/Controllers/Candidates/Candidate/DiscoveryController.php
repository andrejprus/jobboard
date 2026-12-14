<?php

namespace App\Http\Controllers\Candidates\Candidate;

use App\Actions\Candidates\UpdateSavedJobSearch;
use App\Actions\SavedSearches\RenameSavedSearch;
use App\Enums\SavedSearches\SavedSearchKind;
use App\Http\Requests\Candidates\CandidateJobsPageRequest;
use App\Http\Requests\Companies\SearchCompaniesRequest;
use App\Http\Requests\Jobs\JobCardStatesRequest;
use App\Http\Requests\Jobs\JobDiscoveryRequest;
use App\Http\Requests\SavedSearches\RenameSavedSearchRequest;
use App\Http\Requests\SavedSearches\SaveJobSearchRequest;
use App\Http\Requests\Support\PageRequest;
use App\Http\Resources\Candidates\Candidate\CompanyOptionResource;
use App\Http\Resources\Candidates\Candidate\FavoriteStatusResource;
use App\Http\Resources\Jobs\Candidate\DiscoveryJobResource;
use App\Http\Resources\Jobs\Candidate\JobCardStateResource;
use App\Http\Resources\Jobs\PartnerVacancyResource;
use App\Http\Resources\Jobs\UztVacancyResource;
use App\Http\Resources\SavedSearches\Candidate\SavedSearchResource;
use App\Queries\Candidates\CandidateDiscovery;
use App\Queries\Companies\CompanyCatalog;
use App\Queries\Jobs\ExternalVacancyConditions;
use App\Queries\Jobs\JobDiscovery;
use App\Queries\Jobs\JobFilterLabels;
use App\Queries\Jobs\PartnerSearch;
use App\Queries\Jobs\UztSearch;
use App\Services\Favorites\FavoriteJobs;
use App\Services\SavedSearches\SavedJobSearches;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DiscoveryController
{
    public function jobs(
        CandidateJobsPageRequest $request,
        CandidateDiscovery $discovery,
        JobFilterLabels $labels,
        PartnerSearch $partners,
        UztSearch $uzt,
        ExternalVacancyConditions $conditions,
    ): AnonymousResourceCollection {
        $filters = $request->safe()->except('page');
        $page = $request->pageNumber();
        $jobs = $discovery->jobs($request->user(), $filters, $request->location(), $page);

        return DiscoveryJobResource::collection($jobs->withQueryString())
            ->additional($labels->forResults($filters, $request->location())
                + PartnerVacancyResource::section($partners->page($filters, $page, 12, $conditions))
                + UztVacancyResource::section($uzt->page($filters, $page, 12, $conditions)));
    }

    public function cardStates(JobCardStatesRequest $request): JsonResponse
    {
        return JobCardStateResource::collection(JobDiscovery::cardStates($request->user(), $request->validated('job_ids')))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function recommendations(PageRequest $request, CandidateDiscovery $discovery): AnonymousResourceCollection
    {
        return DiscoveryJobResource::collection($discovery->recommendations($request->user(), $request->pageNumber())->withQueryString());
    }

    public function favorites(PageRequest $request, CandidateDiscovery $discovery): AnonymousResourceCollection
    {
        return DiscoveryJobResource::collection($discovery->favorites($request->user(), $request->pageNumber())->withQueryString());
    }

    public function saveFavorite(Request $request, int $id): FavoriteStatusResource
    {
        FavoriteJobs::add($request->user(), $id);

        return new FavoriteStatusResource(true);
    }

    public function removeFavorite(Request $request, int $id): FavoriteStatusResource
    {
        FavoriteJobs::remove($request->user(), $id);

        return new FavoriteStatusResource(false);
    }

    public function searches(PageRequest $request, CandidateDiscovery $discovery): AnonymousResourceCollection
    {
        return SavedSearchResource::collection($discovery->searches($request->user(), $request->pageNumber()));
    }

    public function savedMatches(PageRequest $request, CandidateDiscovery $discovery): AnonymousResourceCollection
    {
        return DiscoveryJobResource::collection($discovery->savedMatches($request->user(), $request->pageNumber())->withQueryString());
    }

    public function saveSearch(SaveJobSearchRequest $request): JsonResponse
    {
        $saved = SavedJobSearches::save($request->user(), $request->validated());

        return (new SavedSearchResource($saved))->response()->setStatusCode(201);
    }

    public function updateSearch(JobDiscoveryRequest $request, int $id, UpdateSavedJobSearch $update): SavedSearchResource
    {
        return new SavedSearchResource($update->execute($request->user(), $id, $request->validated()));
    }

    public function renameSearch(RenameSavedSearchRequest $request, int $id, RenameSavedSearch $action): SavedSearchResource
    {
        return new SavedSearchResource($action->execute($request->user(), SavedSearchKind::Jobs, $id, $request->validated('title')));
    }

    public function removeSearch(Request $request, int $id): Response
    {
        SavedJobSearches::remove($request->user(), $id);

        return response()->noContent();
    }

    public function companies(SearchCompaniesRequest $request, CompanyCatalog $catalog): AnonymousResourceCollection
    {
        $input = $request->validated();

        return CompanyOptionResource::collection($catalog->search($input['search'] ?? null, $input['ids'] ?? []));
    }
}
