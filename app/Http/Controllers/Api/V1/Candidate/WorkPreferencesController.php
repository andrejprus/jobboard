<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Requests\Candidate\UpdateWorkPreferencesRequest;
use App\Support\Candidates\Preferences\WorkPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkPreferencesController
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => WorkPreferences::read($request->user())])->header('Cache-Control', 'no-store');
    }

    public function update(UpdateWorkPreferencesRequest $request): JsonResponse
    {
        return response()->json([
            'data' => WorkPreferences::update($request->user(), $request->validated()),
        ])->header('Cache-Control', 'no-store');
    }
}
