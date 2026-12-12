<?php

namespace App\Http\Controllers\JobCategories\Admin;

use App\Actions\JobCategories\ReviewProfessionSuggestion;
use App\Http\Requests\JobCategories\ReviewProfessionSuggestionRequest;
use App\Http\Resources\JobCategories\ProfessionSuggestionResource;
use App\Models\JobCategories\ProfessionSuggestion;
use App\Queries\JobCategories\ProfessionSuggestions;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class ProfessionSuggestionController
{
    public function index(ReviewProfessionSuggestionRequest $request, ProfessionSuggestions $suggestions): JsonResponse
    {
        Gate::authorize('viewAny', ProfessionSuggestion::class);
        $page = $suggestions->paginate($request->status(), $request->pageNumber())->appends($request->validated());

        return ProfessionSuggestionResource::collection($page)->response()->header('Cache-Control', 'private, no-store');
    }

    public function update(
        ReviewProfessionSuggestionRequest $request,
        ProfessionSuggestion $suggestion,
        ReviewProfessionSuggestion $review,
        ProfessionSuggestions $suggestions,
    ): ProfessionSuggestionResource {
        Gate::authorize('update', $suggestion);
        $row = $review->run($request->user(), $suggestion, $request->status(),
            $request->safe()->nullableInteger('profession_id'), $request->validated('review_note'));

        return new ProfessionSuggestionResource($suggestions->details($row));
    }
}
