<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Resources\Candidate\DiscoveryJobResource;
use App\Http\Resources\Candidate\SavedSearchResource;
use App\Models\Candidate\SavedSearch;
use App\Models\Company;
use App\Models\JobListing;
use App\Support\BooleanSearch;
use App\Support\Candidates\JobDiscovery;
use App\Support\Geography\LocationFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class DiscoveryController
{
    public function jobs(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(JobDiscovery::rules());
        LocationFilters::resolve($filters);
        $query = JobDiscovery::apply(JobDiscovery::query($request->user()), $filters);

        return DiscoveryJobResource::collection($query->latest()->orderByDesc('id')->paginate(12)->withQueryString());
    }

    public function recommendations(Request $request): AnonymousResourceCollection
    {
        return DiscoveryJobResource::collection(JobDiscovery::recommendations($request->user())
            ->latest()->orderByDesc('id')->paginate(12)->withQueryString());
    }

    public function favorites(Request $request): AnonymousResourceCollection
    {
        $query = JobDiscovery::query($request->user())->whereIn('job_listings.id', DB::table('candidate_favorites')
            ->where('user_id', $request->user()->id)->select('job_id'));

        return DiscoveryJobResource::collection($query->latest()->orderByDesc('id')->paginate(12)->withQueryString());
    }

    public function saveFavorite(Request $request, int $id): JsonResponse
    {
        JobListing::query()->available()->findOrFail($id);
        $row = ['user_id' => $request->user()->id, 'job_id' => $id, 'created_at' => now()];
        DB::table('candidate_favorites')->insertOrIgnore($row);

        return response()->json(['data' => ['is_favorite' => true]]);
    }

    public function removeFavorite(Request $request, int $id): JsonResponse
    {
        DB::table('candidate_favorites')->where('user_id', $request->user()->id)->where('job_id', $id)->delete();

        return response()->json(['data' => ['is_favorite' => false]]);
    }

    public function searches(Request $request): AnonymousResourceCollection
    {
        return SavedSearchResource::collection(SavedSearch::query()->where('user_id', $request->user()->id)
            ->latest()->orderByDesc('id')->paginate(20));
    }

    public function saveSearch(Request $request): JsonResponse
    {
        $data = $request->validate(['title' => 'required|string|max:100', ...JobDiscovery::rules()]);
        LocationFilters::resolve($data);
        $userId = $request->user()->id;

        $saved = DB::transaction(function () use ($data, $userId) {
            abort_if(SavedSearch::query()->where('user_id', $userId)->count() >= 50, 422, 'You can save up to 50 searches.');

            return SavedSearch::query()->create([
                'user_id' => $userId,
                'title' => $data['title'],
                'filters' => array_filter(Arr::except($data, 'title'), fn ($value) => $value !== null),
            ]);
        }, attempts: 3);

        return (new SavedSearchResource($saved))->response()->setStatusCode(201);
    }

    public function removeSearch(Request $request, int $id): Response
    {
        SavedSearch::query()->where('user_id', $request->user()->id)->findOrFail($id)->delete();

        return response()->noContent();
    }

    public function companies(Request $request): JsonResponse
    {
        $input = $request->validate([
            'search' => 'nullable|string|max:150',
            'ids' => 'nullable|array|max:200',
            'ids.*' => 'integer|distinct',
        ]);
        $query = Company::query();
        if (filled($input['search'] ?? null)) {
            BooleanSearch::whereContains($query, 'companies.name', $input['search']);
        } else {
            $query->whereKey($input['ids'] ?? []);
        }

        return response()->json(['data' => $query->orderBy('name')->limit(200)->get(['id', 'name'])]);
    }
}
