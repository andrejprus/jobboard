<?php

namespace App\Http\Controllers\Companies\Candidate;

use App\Actions\SavedSearches\RenameSavedSearch;
use App\Enums\SavedSearches\SavedSearchKind;
use App\Http\Requests\Companies\Public\SaveCompanySearchRequest;
use App\Http\Requests\SavedSearches\RenameSavedSearchRequest;
use App\Http\Requests\Support\PageRequest;
use App\Http\Resources\SavedSearches\Candidate\SavedSearchResource;
use App\Services\SavedSearches\SavedJobSearches;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class CompanySearchController
{
    public function index(PageRequest $request): AnonymousResourceCollection
    {
        return SavedSearchResource::collection(SavedJobSearches::forUser($request->user(), SavedSearchKind::Companies)
            ->latest('id')->paginate(50, page: $request->pageNumber()));
    }

    public function store(SaveCompanySearchRequest $request): JsonResponse
    {
        $search = SavedJobSearches::save($request->user(), $request->selection(), SavedSearchKind::Companies);

        return (new SavedSearchResource($search))->response()->setStatusCode(201);
    }

    public function renameSearch(RenameSavedSearchRequest $request, int $id, RenameSavedSearch $action): SavedSearchResource
    {
        return new SavedSearchResource($action->execute($request->user(), SavedSearchKind::Companies, $id, $request->validated('title')));
    }

    public function destroy(Request $request, int $id): Response
    {
        SavedJobSearches::remove($request->user(), $id, SavedSearchKind::Companies);

        return response()->noContent();
    }
}
