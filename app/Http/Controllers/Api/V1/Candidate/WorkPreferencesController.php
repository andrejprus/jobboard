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
        return $this->response(WorkPreferences::read($request->user()));
    }

    public function update(UpdateWorkPreferencesRequest $request): JsonResponse
    {
        return $this->response(WorkPreferences::update($request->user(), $request->validated()));
    }

    private function response(array $data): JsonResponse
    {
        return response()->json(['data' => $data, 'places' => WorkPreferences::places($data)])
            ->header('Cache-Control', 'no-store');
    }
}
