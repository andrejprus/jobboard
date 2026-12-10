<?php

namespace App\Http\Controllers\CandidateProfiles\Candidate;

use App\Actions\CandidateProfiles\ProfileEntryWriter;
use App\Actions\CandidateProfiles\ReorderWorkExperience;
use App\Http\Requests\CandidateProfiles\ReorderWorkExperienceRequest;
use App\Http\Requests\CandidateProfiles\SearchProfileEntriesRequest;
use App\Http\Requests\CandidateProfiles\StoreProfileEntryRequest;
use App\Http\Requests\CandidateProfiles\UpdateProfileEntryRequest;
use App\Http\Resources\CandidateProfiles\Candidate\ProfileEntryResource;
use App\Http\Resources\CandidateProfiles\Candidate\ProfileOrderResource;
use App\Queries\CandidateProfiles\ProfileAssetQuery;
use App\Queries\CandidateProfiles\ProfileEntries;
use App\Services\Integrations\CareerFileStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileEntryController
{
    public function index(SearchProfileEntriesRequest $request, ProfileEntries $entries): AnonymousResourceCollection
    {
        $page = $entries->paginate($request->user()->id, $request->validated('type'), $request->pageNumber(), $request->validated('q'));

        return ProfileEntryResource::collection($page->withQueryString());
    }

    public function store(StoreProfileEntryRequest $request, ProfileEntryWriter $writer, ProfileEntries $entries): JsonResponse
    {
        $entry = $writer->create($request->user(), $request->validated('type'), $request->changes());

        return (new ProfileEntryResource($entries->withDetails($entry)))->response()->setStatusCode(201);
    }

    public function update(UpdateProfileEntryRequest $request, ProfileEntryWriter $writer, ProfileEntries $entries): ProfileEntryResource
    {
        $entry = $request->entry();
        $writer->save($request->user(), $entry, $request->changes());

        return new ProfileEntryResource($entries->withDetails($entry));
    }

    public function destroy(Request $request, int $id, ProfileEntries $entries, ProfileEntryWriter $writer): Response
    {
        $user = $request->user();
        $writer->destroy($user, $entries->owned($user->id, $id));

        return response()->noContent();
    }

    public function document(Request $request, int $id, ProfileEntries $entries, ProfileAssetQuery $assets): StreamedResponse
    {
        return CareerFileStorage::read($assets->certificate($entries->owned($request->user()->id, $id)));
    }

    public function orderWork(ReorderWorkExperienceRequest $request, ReorderWorkExperience $reorder): ProfileOrderResource
    {
        $reorder($request->user()->id, $request->validated('ids'));

        return new ProfileOrderResource(true);
    }
}
