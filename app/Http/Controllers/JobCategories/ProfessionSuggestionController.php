<?php

namespace App\Http\Controllers\JobCategories;

use App\Actions\JobCategories\SubmitProfessionSuggestion;
use App\Http\Requests\JobCategories\StoreProfessionSuggestionRequest;
use App\Http\Resources\JobCategories\ProfessionSuggestionResource;
use App\Models\JobCategories\ProfessionSuggestion;
use App\Queries\JobCategories\ProfessionSuggestions;
use App\Services\CompanyTeams\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class ProfessionSuggestionController
{
    public function store(
        StoreProfessionSuggestionRequest $request,
        CompanyContext $context,
        SubmitProfessionSuggestion $submit,
        ProfessionSuggestions $suggestions,
    ): JsonResponse {
        $company = $context->require($request->user(), $request->safe()->nullableInteger('company_id'));
        Gate::authorize('create', [ProfessionSuggestion::class, $company]);
        $row = $submit->run($request->user(), $company, $request->suggestion());

        return (new ProfessionSuggestionResource($suggestions->details($row)))
            ->response()->setStatusCode($row->wasRecentlyCreated ? 201 : 200);
    }
}
